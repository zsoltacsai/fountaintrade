<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Tests\Sales;

use Carbon\CarbonImmutable;
use FountainTrade\Cash\Contracts\CashBook;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Pos\Closings\DailyClosingService;
use FountainTrade\Pos\Contracts\DailyClosingDirectory;
use FountainTrade\Pos\Contracts\PaymentBreakdownRow;
use FountainTrade\Pos\Contracts\PaymentMethod;
use FountainTrade\Pos\Contracts\SaleDirectory;
use FountainTrade\Pos\Models\Sale;
use FountainTrade\Pos\Models\SaleReturn;
use FountainTrade\Pos\Tests\Concerns\InteractsWithPosTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class CashRoundingSaleTest extends TestCase
{
    use InteractsWithPosTenants;
    use RefreshDatabase;

    public function test_a_cash_sale_is_charged_the_rounded_amount_and_the_difference_is_stored(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $cash = $this->app->make(CashBook::class);
        $this->actingAs($manager);
        $register = $cash->createRegister($locationId, 'Desk 1', 'HUF', $manager->id);
        $session = $cash->open($register->id, '0', $manager->id);

        $this->actingAs($manager)
            ->postJson(route('pos.store'), $this->salePayload($locationId, [
                'cash_received' => '2000',
                'lines' => [$this->line('1002')],
            ]))
            ->assertCreated()
            ->assertJsonPath('sale.gross_total', 1273)
            ->assertJsonPath('sale.rounding_total', 2)
            ->assertJsonPath('sale.payable_total', 1275)
            ->assertJsonPath('sale.paid_total', 2000)
            ->assertJsonPath('sale.change_total', 725);

        $sale = Sale::withoutTenantScope()->firstOrFail();

        $this->assertSame(1273, $sale->gross_total);
        $this->assertSame(2, $sale->rounding_total);
        $this->assertSame(1275, (int) DB::table('cash_sessions')->where('id', $session->id)->value('expected_cash'));

        $data = $this->app->make(SaleDirectory::class)->find($sale->id);
        $this->assertNotNull($data);
        $this->assertSame(2, $data->roundingTotal);
    }

    public function test_cash_that_covers_the_gross_but_not_the_rounded_amount_is_short(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->postJson(route('pos.store'), $this->salePayload($locationId, [
                'cash_received' => '1274',
                'lines' => [$this->line('1002')],
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('cash_received');

        $this->assertSame(0, Sale::withoutTenantScope()->count());

        $this->actingAs($manager)
            ->postJson(route('pos.store'), $this->salePayload($locationId, [
                'cash_received' => '1275',
                'lines' => [$this->line('1002')],
            ]))
            ->assertCreated()
            ->assertJsonPath('sale.change_total', 0);
    }

    public function test_a_rounding_down_sale_charges_less_than_the_gross(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->postJson(route('pos.store'), $this->salePayload($locationId, [
                'cash_received' => '1270',
                'lines' => [$this->line('1000.8')],
            ]))
            ->assertCreated()
            ->assertJsonPath('sale.gross_total', 1271)
            ->assertJsonPath('sale.rounding_total', -1)
            ->assertJsonPath('sale.payable_total', 1270)
            ->assertJsonPath('sale.change_total', 0);
    }

    public function test_a_card_sale_is_not_rounded(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->postJson(route('pos.store'), $this->salePayload($locationId, [
                'payment_method' => 'card',
                'cash_received' => null,
                'lines' => [$this->line('1002')],
            ]))
            ->assertCreated()
            ->assertJsonPath('sale.gross_total', 1273)
            ->assertJsonPath('sale.rounding_total', 0)
            ->assertJsonPath('sale.paid_total', 1273);
    }

    public function test_the_receipt_shows_the_rounding_and_the_amount_due(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $saleId = (int) $this->actingAs($manager)
            ->postJson(route('pos.store'), $this->salePayload($locationId, [
                'cash_received' => '1275',
                'lines' => [$this->line('1002')],
            ]))
            ->assertCreated()
            ->json('sale.id');

        $this->actingAs($manager)
            ->getJson(route('pos.sales.receipt', ['sale' => $saleId]))
            ->assertOk()
            ->assertJsonPath('receipt.gross_total', 1273)
            ->assertJsonPath('receipt.rounding_total', 2)
            ->assertJsonPath('receipt.payable_total', 1275);
    }

    public function test_a_cash_storno_refunds_the_rounded_amount_and_nets_the_drawer_to_zero(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $cash = $this->app->make(CashBook::class);
        $this->actingAs($manager);
        $register = $cash->createRegister($locationId, 'Desk 1', 'HUF', $manager->id);
        $session = $cash->open($register->id, '0', $manager->id);

        $saleId = (int) $this->actingAs($manager)
            ->postJson(route('pos.store'), $this->salePayload($locationId, [
                'cash_received' => '1275',
                'lines' => [$this->line('1002')],
            ]))
            ->assertCreated()
            ->json('sale.id');

        $this->actingAs($manager)
            ->postJson(route('pos.returns.storno', ['sale' => $saleId]), ['refund_method' => 'cash'])
            ->assertCreated()
            ->assertJsonPath('return.gross_total', 1273)
            ->assertJsonPath('return.rounding_total', 2);

        $this->assertSame(2, SaleReturn::withoutTenantScope()->firstOrFail()->rounding_total);
        $this->assertSame(0, (int) DB::table('cash_sessions')->where('id', $session->id)->value('expected_cash'));
    }

    public function test_a_card_refund_of_a_cash_sale_keeps_the_rounding_difference_out_of_the_drawer(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $cash = $this->app->make(CashBook::class);
        $this->actingAs($manager);
        $register = $cash->createRegister($locationId, 'Desk 1', 'HUF', $manager->id);
        $session = $cash->open($register->id, '0', $manager->id);

        $saleId = (int) $this->actingAs($manager)
            ->postJson(route('pos.store'), $this->salePayload($locationId, [
                'cash_received' => '1275',
                'lines' => [$this->line('1002')],
            ]))
            ->assertCreated()
            ->json('sale.id');

        $this->actingAs($manager)
            ->postJson(route('pos.returns.storno', ['sale' => $saleId]), ['refund_method' => 'card'])
            ->assertCreated()
            ->assertJsonPath('return.rounding_total', 0);

        $this->assertSame(1275, (int) DB::table('cash_sessions')->where('id', $session->id)->value('expected_cash'));
    }

    public function test_partial_cash_returns_are_rounded_individually(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $cash = $this->app->make(CashBook::class);
        $this->actingAs($manager);
        $register = $cash->createRegister($locationId, 'Desk 1', 'HUF', $manager->id);
        $session = $cash->open($register->id, '10000', $manager->id);

        $sale = $this->actingAs($manager)
            ->postJson(route('pos.store'), $this->salePayload($locationId, [
                'cash_received' => '2545',
                'lines' => [$this->line('1002'), $this->line('1003')],
            ]))
            ->assertCreated()
            ->assertJsonPath('sale.gross_total', 2547)
            ->assertJsonPath('sale.rounding_total', -2);

        $saleId = (int) $sale->json('sale.id');
        $firstLineId = (int) $sale->json('sale.lines.0.id');
        $secondLineId = (int) $sale->json('sale.lines.1.id');

        $this->actingAs($manager)
            ->postJson(route('pos.returns.store', ['sale' => $saleId]), [
                'refund_method' => 'cash',
                'lines' => [['sale_line_id' => $firstLineId, 'quantity' => '1']],
            ])
            ->assertCreated()
            ->assertJsonPath('return.gross_total', 1273)
            ->assertJsonPath('return.rounding_total', 2);

        $this->actingAs($manager)
            ->postJson(route('pos.returns.store', ['sale' => $saleId]), [
                'refund_method' => 'cash',
                'lines' => [['sale_line_id' => $secondLineId, 'quantity' => '1']],
            ])
            ->assertCreated()
            ->assertJsonPath('return.gross_total', 1274)
            ->assertJsonPath('return.rounding_total', 1);

        $this->assertSame([2, 1], SaleReturn::withoutTenantScope()->orderBy('id')->pluck('rounding_total')->all());
        $this->assertSame(9995, (int) DB::table('cash_sessions')->where('id', $session->id)->value('expected_cash'));
    }

    public function test_a_card_sale_returned_in_cash_is_rounded_on_the_refund(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $cash = $this->app->make(CashBook::class);
        $this->actingAs($manager);
        $register = $cash->createRegister($locationId, 'Desk 1', 'HUF', $manager->id);
        $session = $cash->open($register->id, '10000', $manager->id);

        $sale = $this->actingAs($manager)
            ->postJson(route('pos.store'), $this->salePayload($locationId, [
                'payment_method' => 'card',
                'cash_received' => null,
                'lines' => [$this->line('1002')],
            ]))
            ->assertCreated()
            ->assertJsonPath('sale.rounding_total', 0);

        $this->actingAs($manager)
            ->postJson(route('pos.returns.store', ['sale' => (int) $sale->json('sale.id')]), [
                'refund_method' => 'cash',
                'lines' => [['sale_line_id' => (int) $sale->json('sale.lines.0.id'), 'quantity' => '1']],
            ])
            ->assertCreated()
            ->assertJsonPath('return.gross_total', 1273)
            ->assertJsonPath('return.rounding_total', 2);

        $this->assertSame(8725, (int) DB::table('cash_sessions')->where('id', $session->id)->value('expected_cash'));
    }

    public function test_the_closing_reports_the_rounding_per_payment_method(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->postJson(route('pos.store'), $this->salePayload($locationId, [
                'cash_received' => '1275',
                'lines' => [$this->line('1002')],
            ]))
            ->assertCreated();
        $this->actingAs($manager)
            ->postJson(route('pos.store'), $this->salePayload($locationId, [
                'payment_method' => 'card',
                'cash_received' => null,
                'lines' => [$this->line('1002')],
            ]))
            ->assertCreated();

        $saleDay = $this->app->make(DailyClosingService::class)->today();
        $this->travelTo(now()->addDay());
        $closing = $this->app->make(DailyClosingService::class)->close($saleDay, null, null, $manager->id);
        $rounding = [];
        $netGross = [];

        foreach ($closing->paymentBreakdown as $row) {
            $rounding[$row->paymentMethod->value] = $row->salesRounding;
            $netGross[$row->paymentMethod->value] = $row->netGross;
        }

        $this->assertSame(2546, $closing->grossTotal);
        $this->assertSame(1273, $netGross[PaymentMethod::Cash->value] ?? null);
        $this->assertSame(2, $rounding[PaymentMethod::Cash->value] ?? null);
        $this->assertSame(0, $rounding[PaymentMethod::Card->value] ?? null);

        $stored = $this->app->make(DailyClosingDirectory::class)->find($closing->id);
        $this->assertNotNull($stored);
        $this->assertSame(2, array_sum(array_map(static fn (PaymentBreakdownRow $row): int => $row->salesRounding, $stored->paymentBreakdown)));
        $this->assertInstanceOf(CarbonImmutable::class, $stored->windowStartsAt);
    }

    /**
     * @return array<string, string|null>
     */
    private function line(string $unitPrice): array
    {
        return [
            'product_sku' => null,
            'description' => 'Rounded line',
            'quantity' => '1',
            'unit_price' => $unitPrice,
            'vat_rate_code' => 'standard',
        ];
    }
}
