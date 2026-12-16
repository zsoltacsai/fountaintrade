<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Tests\Returns;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Pos\Returns\ReturnSubmissionLedger;
use FountainTrade\Pos\Tests\Concerns\InteractsWithPosTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class ReturnIdempotencyTest extends TestCase
{
    use InteractsWithPosTenants;
    use RefreshDatabase;

    public function test_a_repeated_return_with_the_same_key_replays_the_first_result(): void
    {
        [$manager, $saleId, $lineId] = $this->soldItem(3);
        $key = (string) Str::uuid();
        $payload = ['refund_method' => 'card', 'lines' => [['sale_line_id' => $lineId, 'quantity' => '1']]];

        $first = $this->actingAs($manager)
            ->postJson(route('pos.returns.store', ['sale' => $saleId]), $payload, [ReturnSubmissionLedger::HEADER => $key])
            ->assertCreated();

        $second = $this->actingAs($manager)
            ->postJson(route('pos.returns.store', ['sale' => $saleId]), $payload, [ReturnSubmissionLedger::HEADER => $key])
            ->assertOk()
            ->assertHeader('Idempotent-Replayed', 'true');

        $this->assertSame($first->json('return.id'), $second->json('return.id'));
        $this->assertSame(1, DB::table('pos_returns')->count());
        $this->assertSame(1, DB::table('pos_return_submissions')->count());
    }

    public function test_a_repeated_storno_with_the_same_key_replays_the_first_result(): void
    {
        [$manager, $saleId] = $this->soldItem(1);
        $key = (string) Str::uuid();

        $first = $this->actingAs($manager)
            ->postJson(route('pos.returns.storno', ['sale' => $saleId]), ['refund_method' => 'card'], [ReturnSubmissionLedger::HEADER => $key])
            ->assertCreated();

        $second = $this->actingAs($manager)
            ->postJson(route('pos.returns.storno', ['sale' => $saleId]), ['refund_method' => 'card'], [ReturnSubmissionLedger::HEADER => $key])
            ->assertOk();

        $this->assertSame($first->json('return.id'), $second->json('return.id'));
        $this->assertSame(1, DB::table('pos_returns')->count());
    }

    public function test_the_same_key_with_a_different_return_is_refused(): void
    {
        [$manager, $saleId, $lineId] = $this->soldItem(3);
        $key = (string) Str::uuid();

        $this->actingAs($manager)
            ->postJson(route('pos.returns.store', ['sale' => $saleId]), ['refund_method' => 'card', 'lines' => [['sale_line_id' => $lineId, 'quantity' => '1']]], [ReturnSubmissionLedger::HEADER => $key])
            ->assertCreated();

        $this->actingAs($manager)
            ->postJson(route('pos.returns.store', ['sale' => $saleId]), ['refund_method' => 'card', 'lines' => [['sale_line_id' => $lineId, 'quantity' => '2']]], [ReturnSubmissionLedger::HEADER => $key])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('sale');

        $this->assertSame(1, DB::table('pos_returns')->count());
    }

    public function test_a_failed_return_leaves_the_key_free(): void
    {
        [$manager, $saleId, $lineId] = $this->soldItem(1);
        $key = (string) Str::uuid();

        $this->actingAs($manager)
            ->postJson(route('pos.returns.store', ['sale' => $saleId]), ['refund_method' => 'card', 'lines' => [['sale_line_id' => $lineId, 'quantity' => '5']]], [ReturnSubmissionLedger::HEADER => $key])
            ->assertUnprocessable();

        $this->assertSame(0, DB::table('pos_return_submissions')->count());

        $this->actingAs($manager)
            ->postJson(route('pos.returns.store', ['sale' => $saleId]), ['refund_method' => 'card', 'lines' => [['sale_line_id' => $lineId, 'quantity' => '1']]], [ReturnSubmissionLedger::HEADER => $key])
            ->assertCreated();
    }

    public function test_a_malformed_key_is_refused(): void
    {
        [$manager, $saleId, $lineId] = $this->soldItem(1);

        $this->actingAs($manager)
            ->postJson(route('pos.returns.store', ['sale' => $saleId]), ['refund_method' => 'card', 'lines' => [['sale_line_id' => $lineId, 'quantity' => '1']]], [ReturnSubmissionLedger::HEADER => 'not-a-key'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('sale');

        $this->assertSame(0, DB::table('pos_returns')->count());
    }

    /**
     * @return array{0: User, 1: int, 2: int}
     */
    private function soldItem(int $quantity): array
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $sale = $this->actingAs($manager)
            ->postJson(route('pos.store'), $this->salePayload($locationId, [
                'payment_method' => 'card',
                'cash_received' => null,
                'lines' => [[
                    'product_sku' => null,
                    'description' => 'Returnable',
                    'quantity' => (string) $quantity,
                    'unit_price' => '1000',
                    'vat_rate_code' => 'standard',
                ]],
            ]))
            ->assertCreated();

        return [$manager, (int) $sale->json('sale.id'), (int) $sale->json('sale.lines.0.id')];
    }
}
