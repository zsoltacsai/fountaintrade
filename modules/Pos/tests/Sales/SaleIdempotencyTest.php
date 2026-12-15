<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Tests\Sales;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Pos\Models\Sale;
use FountainTrade\Pos\Sales\SaleSubmissionLedger;
use FountainTrade\Pos\Tests\Concerns\InteractsWithPosTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class SaleIdempotencyTest extends TestCase
{
    use InteractsWithPosTenants;
    use RefreshDatabase;

    public function test_the_same_key_and_content_returns_the_original_sale_instead_of_recording_another(): void
    {
        [$tenantId, $manager, $locationId] = $this->till();
        $key = (string) Str::uuid();

        $first = $this->actingAs($manager)
            ->postJson(route('pos.store'), $this->salePayload($locationId), [SaleSubmissionLedger::HEADER => $key])
            ->assertCreated();

        $second = $this->actingAs($manager)
            ->postJson(route('pos.store'), $this->salePayload($locationId), [SaleSubmissionLedger::HEADER => $key])
            ->assertOk()
            ->assertHeader('Idempotent-Replayed', 'true');

        $this->assertSame($first->json('sale.id'), $second->json('sale.id'));
        $this->assertSame($first->json('sale.receipt_number'), $second->json('sale.receipt_number'));
        $this->assertSame(1, Sale::withoutTenantScope()->where('tenant_id', $tenantId)->count());
    }

    public function test_a_browser_replay_redirects_like_the_original_without_a_second_sale(): void
    {
        [$tenantId, $manager, $locationId] = $this->till();
        $key = (string) Str::uuid();

        $this->actingAs($manager)->post(route('pos.store'), $this->salePayload($locationId), [SaleSubmissionLedger::HEADER => $key])
            ->assertRedirect(route('pos.index'))->assertSessionHasNoErrors();
        $this->actingAs($manager)->post(route('pos.store'), $this->salePayload($locationId), [SaleSubmissionLedger::HEADER => $key])
            ->assertRedirect(route('pos.index'))->assertSessionHasNoErrors();

        $this->assertSame(1, Sale::withoutTenantScope()->where('tenant_id', $tenantId)->count());
    }

    public function test_the_replay_survives_a_lost_cache(): void
    {
        [$tenantId, $manager, $locationId] = $this->till();
        $key = (string) Str::uuid();

        $this->actingAs($manager)->postJson(route('pos.store'), $this->salePayload($locationId), [SaleSubmissionLedger::HEADER => $key])->assertCreated();

        Cache::flush();
        $this->travel(2)->hours();

        $this->actingAs($manager)->postJson(route('pos.store'), $this->salePayload($locationId), [SaleSubmissionLedger::HEADER => $key])->assertOk();

        $this->assertSame(1, Sale::withoutTenantScope()->where('tenant_id', $tenantId)->count());
    }

    public function test_the_same_key_with_different_content_is_refused_and_never_replayed(): void
    {
        [$tenantId, $manager, $locationId] = $this->till();
        $key = (string) Str::uuid();

        $this->actingAs($manager)->postJson(route('pos.store'), $this->salePayload($locationId), [SaleSubmissionLedger::HEADER => $key])->assertCreated();

        $this->actingAs($manager)
            ->postJson(route('pos.store'), $this->salePayload($locationId, ['note' => 'changed']), [SaleSubmissionLedger::HEADER => $key])
            ->assertStatus(422)
            ->assertJsonValidationErrors('sale');

        $this->assertSame(1, Sale::withoutTenantScope()->where('tenant_id', $tenantId)->count());
    }

    public function test_the_same_values_in_another_number_format_replay_the_original_sale(): void
    {
        [$tenantId, $manager, $locationId] = $this->till();
        $key = (string) Str::uuid();
        $line = static fn (string $quantity, string $price): array => [[
            'product_sku' => null,
            'description' => 'Manual line',
            'quantity' => $quantity,
            'unit_price' => $price,
            'vat_rate_code' => 'standard',
        ]];

        $first = $this->actingAs($manager)
            ->postJson(route('pos.store'), $this->salePayload($locationId, ['cash_received' => '2000', 'lines' => $line('2', '500')]), [SaleSubmissionLedger::HEADER => $key])
            ->assertCreated();

        $second = $this->actingAs($manager)
            ->postJson(route('pos.store'), $this->salePayload($locationId, ['cash_received' => '2000.00', 'lines' => $line('2.000', '500.00')]), [SaleSubmissionLedger::HEADER => $key])
            ->assertOk()
            ->assertHeader('Idempotent-Replayed', 'true');

        $third = $this->actingAs($manager)
            ->postJson(route('pos.store'), $this->salePayload($locationId, ['cash_received' => '2000,0', 'lines' => $line('2,0', '500,0')]), [SaleSubmissionLedger::HEADER => $key])
            ->assertOk()
            ->assertHeader('Idempotent-Replayed', 'true');

        $this->assertSame($first->json('sale.id'), $second->json('sale.id'));
        $this->assertSame($first->json('sale.id'), $third->json('sale.id'));
        $this->assertSame(1, Sale::withoutTenantScope()->where('tenant_id', $tenantId)->count());
    }

    public function test_a_real_value_change_in_another_number_format_is_still_a_conflict(): void
    {
        [$tenantId, $manager, $locationId] = $this->till();
        $key = (string) Str::uuid();
        $line = static fn (string $quantity): array => [[
            'product_sku' => null,
            'description' => 'Manual line',
            'quantity' => $quantity,
            'unit_price' => '500',
            'vat_rate_code' => 'standard',
        ]];

        $this->actingAs($manager)
            ->postJson(route('pos.store'), $this->salePayload($locationId, ['lines' => $line('2')]), [SaleSubmissionLedger::HEADER => $key])
            ->assertCreated();

        $this->actingAs($manager)
            ->postJson(route('pos.store'), $this->salePayload($locationId, ['lines' => $line('2.500')]), [SaleSubmissionLedger::HEADER => $key])
            ->assertStatus(422)
            ->assertJsonValidationErrors('sale');

        $this->assertSame(1, Sale::withoutTenantScope()->where('tenant_id', $tenantId)->count());
    }

    public function test_a_rejected_sale_leaves_no_key_behind(): void
    {
        [$tenantId, $manager, $locationId] = $this->till();
        $key = (string) Str::uuid();

        $this->actingAs($manager)
            ->postJson(route('pos.store'), $this->salePayload($locationId, ['cash_received' => '10']), [SaleSubmissionLedger::HEADER => $key])
            ->assertStatus(422)
            ->assertJsonValidationErrors('cash_received');

        $this->assertSame(0, DB::table(SaleSubmissionLedger::TABLE)->where('tenant_id', $tenantId)->count());

        $this->actingAs($manager)
            ->postJson(route('pos.store'), $this->salePayload($locationId, ['cash_received' => '5000']), [SaleSubmissionLedger::HEADER => $key])
            ->assertCreated();

        $this->assertSame(1, Sale::withoutTenantScope()->where('tenant_id', $tenantId)->count());
        $this->assertSame(1, DB::table(SaleSubmissionLedger::TABLE)->where('tenant_id', $tenantId)->whereNotNull('sale_id')->count());
    }

    public function test_the_key_and_the_sale_are_stored_together(): void
    {
        [$tenantId, $manager, $locationId] = $this->till();
        $key = strtoupper((string) Str::uuid());

        $sale = $this->actingAs($manager)
            ->postJson(route('pos.store'), $this->salePayload($locationId), [SaleSubmissionLedger::HEADER => $key])
            ->assertCreated()
            ->json('sale.id');

        $row = DB::table(SaleSubmissionLedger::TABLE)->where('tenant_id', $tenantId)->first();

        $this->assertNotNull($row);
        $this->assertSame(strtolower($key), $row->idempotency_key);
        $this->assertSame($sale, (int) $row->sale_id);
        $this->assertSame(64, strlen($row->request_hash));
    }

    public function test_requests_without_a_key_behave_as_before(): void
    {
        [$tenantId, $manager, $locationId] = $this->till();

        $this->actingAs($manager)->postJson(route('pos.store'), $this->salePayload($locationId))->assertCreated();
        $this->actingAs($manager)->postJson(route('pos.store'), $this->salePayload($locationId))->assertCreated();

        $this->assertSame(2, Sale::withoutTenantScope()->where('tenant_id', $tenantId)->count());
        $this->assertSame(0, DB::table(SaleSubmissionLedger::TABLE)->where('tenant_id', $tenantId)->count());
    }

    public function test_a_malformed_key_is_rejected(): void
    {
        [$tenantId, $manager, $locationId] = $this->till();

        $this->actingAs($manager)
            ->postJson(route('pos.store'), $this->salePayload($locationId), [SaleSubmissionLedger::HEADER => 'not-a-uuid'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('sale');

        $this->assertSame(0, Sale::withoutTenantScope()->where('tenant_id', $tenantId)->count());
    }

    public function test_another_user_cannot_replay_a_key_with_the_same_content(): void
    {
        [$tenantId, $manager, $locationId] = $this->till();
        $cashier = $this->addTenantMember($tenantId, SystemRole::Cashier);
        $this->actAsTenant($tenantId);
        $key = (string) Str::uuid();

        $this->actingAs($manager)->postJson(route('pos.store'), $this->salePayload($locationId), [SaleSubmissionLedger::HEADER => $key])->assertCreated();
        $this->actingAs($cashier)
            ->postJson(route('pos.store'), $this->salePayload($locationId), [SaleSubmissionLedger::HEADER => $key])
            ->assertStatus(422)
            ->assertJsonValidationErrors('sale');

        $this->assertSame(1, Sale::withoutTenantScope()->where('tenant_id', $tenantId)->count());
    }

    public function test_keys_are_scoped_to_their_tenant(): void
    {
        [$tenantA, $managerA, $locationA] = $this->till();
        [$tenantB, $managerB, $locationB] = $this->till();
        $key = (string) Str::uuid();

        $this->actAsTenant($tenantA);
        $saleA = $this->actingAs($managerA)->postJson(route('pos.store'), $this->salePayload($locationA), [SaleSubmissionLedger::HEADER => $key])->assertCreated()->json('sale.id');

        $this->actAsTenant($tenantB);
        $saleB = $this->actingAs($managerB)->postJson(route('pos.store'), $this->salePayload($locationB), [SaleSubmissionLedger::HEADER => $key])->assertCreated()->json('sale.id');

        $this->assertNotSame($saleA, $saleB);
        $this->assertSame(1, Sale::withoutTenantScope()->where('tenant_id', $tenantA)->count());
        $this->assertSame(1, Sale::withoutTenantScope()->where('tenant_id', $tenantB)->count());
    }

    /**
     * @return array{0: int, 1: User, 2: int}
     */
    private function till(): array
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        return [$tenantId, $manager, $locationId];
    }
}
