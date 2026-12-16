<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Tests\Closings;

use Carbon\CarbonImmutable;
use FountainTrade\Cash\Contracts\CashBook;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use FountainTrade\Pos\Closings\DailyClosingService;
use FountainTrade\Pos\Contracts\DailyClosingDirectory;
use FountainTrade\Pos\Models\DailyClosing;
use FountainTrade\Pos\Tests\Concerns\InteractsWithPosTenants;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

final class DailyClosingTest extends TestCase
{
    use InteractsWithPosTenants;
    use RefreshDatabase;

    private function tenantToday(): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', CarbonImmutable::now('Europe/Budapest')->toDateString(), 'UTC');
    }

    public function test_daily_closing_computes_vat_breakdown_payment_breakdown_and_cash_summary_with_returns(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $cash = $this->app->make(CashBook::class);
        $this->actingAs($manager);
        $register = $cash->createRegister($locationId, 'Front Desk', 'HUF', $manager->id);
        $session = $cash->open($register->id, '10000', $manager->id);

        $cashSale = $this->actingAs($manager)
            ->postJson(route('pos.store'), $this->salePayload($locationId, [
                'payment_method' => 'cash',
                'cash_received' => '10000',
                'lines' => [
                    [
                        'product_sku' => null,
                        'description' => 'Item 27%',
                        'quantity' => '2',
                        'unit_price' => '1000',
                        'vat_rate_code' => 'standard',
                    ],
                    [
                        'product_sku' => null,
                        'description' => 'Book 5%',
                        'quantity' => '1',
                        'unit_price' => '2000',
                        'vat_rate_code' => 'reduced_2',
                    ],
                ],
            ]))
            ->assertCreated();

        $this->actingAs($manager)
            ->postJson(route('pos.store'), $this->salePayload($locationId, [
                'payment_method' => 'card',
                'cash_received' => null,
                'lines' => [[
                    'product_sku' => null,
                    'description' => 'Exempt 0%',
                    'quantity' => '1',
                    'unit_price' => '1000',
                    'vat_rate_code' => 'zero',
                ]],
            ]))
            ->assertCreated();

        $cashSaleId = (int) $cashSale->json('sale.id');
        $line27Id = (int) $cashSale->json('sale.lines.0.id');

        $this->actingAs($manager)
            ->postJson(route('pos.returns.store', ['sale' => $cashSaleId]), [
                'refund_method' => 'cash',
                'lines' => [[
                    'sale_line_id' => $line27Id,
                    'quantity' => '1',
                ]],
            ])
            ->assertCreated();

        $today = $this->tenantToday()->toDateString();
        $this->travelTo(now()->addDay());

        $closingResponse = $this->actingAs($manager)
            ->postJson(route('pos.closings.store'), [
                'date' => $today,
                'note' => 'End of shift',
            ])
            ->assertCreated()
            ->assertJsonPath('closing.sales_count', 2)
            ->assertJsonPath('closing.returns_count', 1)
            ->assertJsonPath('closing.sales_net_total', 5000)
            ->assertJsonPath('closing.sales_vat_total', 640)
            ->assertJsonPath('closing.sales_gross_total', 5640)
            ->assertJsonPath('closing.returns_net_total', 1000)
            ->assertJsonPath('closing.returns_vat_total', 270)
            ->assertJsonPath('closing.returns_gross_total', 1270)
            ->assertJsonPath('closing.net_total', 4000)
            ->assertJsonPath('closing.vat_total', 370)
            ->assertJsonPath('closing.gross_total', 4370)
            ->assertJsonPath('closing.vat_breakdown.0.vat_rate_bp', 2700)
            ->assertJsonPath('closing.vat_breakdown.0.net', 1000)
            ->assertJsonPath('closing.vat_breakdown.0.vat', 270)
            ->assertJsonPath('closing.vat_breakdown.0.gross', 1270)
            ->assertJsonPath('closing.vat_breakdown.1.vat_rate_bp', 500)
            ->assertJsonPath('closing.vat_breakdown.1.net', 2000)
            ->assertJsonPath('closing.vat_breakdown.1.vat', 100)
            ->assertJsonPath('closing.vat_breakdown.1.gross', 2100)
            ->assertJsonPath('closing.vat_breakdown.2.vat_rate_bp', 0)
            ->assertJsonPath('closing.vat_breakdown.2.net', 1000)
            ->assertJsonPath('closing.vat_breakdown.2.vat', 0)
            ->assertJsonPath('closing.vat_breakdown.2.gross', 1000)
            ->assertJsonPath('closing.payment_breakdown.0.payment_method', 'cash')
            ->assertJsonPath('closing.payment_breakdown.0.sales_gross', 4640)
            ->assertJsonPath('closing.payment_breakdown.0.returns_gross', 1270)
            ->assertJsonPath('closing.payment_breakdown.0.net_gross', 3370)
            ->assertJsonPath('closing.payment_breakdown.1.payment_method', 'card')
            ->assertJsonPath('closing.payment_breakdown.1.sales_gross', 1000)
            ->assertJsonPath('closing.payment_breakdown.1.returns_gross', 0)
            ->assertJsonPath('closing.payment_breakdown.1.net_gross', 1000)
            ->assertJsonPath('closing.cash_summary.opening_float_total', 10000)
            ->assertJsonPath('closing.cash_summary.cash_sales_total', 4640)
            ->assertJsonPath('closing.cash_summary.cash_out_total', 1270)
            ->assertJsonPath('closing.cash_summary.expected_cash_total', 13370);

        $closingId = (int) $closingResponse->json('closing.id');

        $this->assertDatabaseHas('core_audit_logs', [
            'action' => 'pos.closing.created',
            'tenant_id' => $tenantId,
            'subject_type' => 'pos_daily_closing',
            'subject_id' => $closingId,
        ]);

        $this->actingAs($manager)
            ->postJson(route('pos.closings.store'), ['date' => $today])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('date');

        $this->actingAs($manager)
            ->getJson(route('pos.closings.show', ['closing' => $closingId]))
            ->assertOk()
            ->assertJsonPath('closing.id', $closingId)
            ->assertJsonPath('closing.cash_summary.sessions.0.session_id', $session->id);

        $directory = $this->app->make(DailyClosingDirectory::class);
        $this->assertNotNull($directory->find($closingId));
        $closedDay = CarbonImmutable::createFromFormat('!Y-m-d', $today, 'UTC');
        $this->assertCount(1, $directory->between($closedDay, $closedDay));
    }

    public function test_daily_closings_are_isolated_per_tenant_and_contract_requires_context(): void
    {
        [$tenantA, $managerA] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB, $managerB] = $this->tenantWithMember(SystemRole::Manager);
        $this->createLocation($tenantA);
        $locationB = $this->createLocation($tenantB);
        $this->actAsTenant($tenantB);

        $this->actingAs($managerB)
            ->postJson(route('pos.store'), $this->salePayload($locationB, [
                'payment_method' => 'card',
                'cash_received' => null,
            ]))
            ->assertCreated();

        $this->actingAs($managerB)
            ->postJson(route('pos.closings.store'), ['date' => $this->tenantToday()->subDay()->toDateString()])
            ->assertCreated();

        $foreignClosingId = (int) DailyClosing::withoutTenantScope()->value('id');

        $this->actAsTenant($tenantA);

        $this->actingAs($managerA)
            ->getJson(route('pos.closings.index'))
            ->assertOk()
            ->assertJsonPath('preview.sales_count', 0)
            ->assertJsonCount(0, 'closings');

        $this->actingAs($managerA)
            ->getJson(route('pos.closings.show', ['closing' => $foreignClosingId]))
            ->assertNotFound();

        $directory = $this->app->make(DailyClosingDirectory::class);
        $this->app->make(ManagesTenantContext::class)->clear();

        $this->expectException(MissingTenantContext::class);
        $directory->recent();
    }

    public function test_multi_day_preview_aggregates_cash_movements_and_uses_end_of_period_balance(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $day1 = $this->tenantToday()->subDay();
        $day2 = $this->tenantToday();

        $cash = $this->app->make(CashBook::class);
        $this->actingAs($manager);
        $register = $cash->createRegister($locationId, 'Main Desk', 'HUF', $manager->id);

        $session1 = $cash->open($register->id, '5000', $manager->id);
        DB::table('cash_sessions')->where('id', $session1->id)->update(['opened_at' => $day1->setTime(9, 0)]);

        $sale1 = $this->actingAs($manager)
            ->postJson(route('pos.store'), $this->salePayload($locationId, [
                'payment_method' => 'cash',
                'cash_received' => '3000',
                'lines' => [[
                    'product_sku' => null,
                    'description' => 'Day 1 Item',
                    'quantity' => '2',
                    'unit_price' => '1000',
                    'vat_rate_code' => 'standard',
                ]],
            ]))
            ->assertCreated();

        $sale1Id = (int) $sale1->json('sale.id');
        DB::table('pos_sales')->where('id', $sale1Id)->update(['completed_at' => $day1->setTime(12, 0)]);
        DB::table('cash_movements')->where('session_id', $session1->id)->update(['occurred_at' => $day1->setTime(12, 0)]);

        $cash->close($session1->id, '7540', $manager->id);
        DB::table('cash_sessions')->where('id', $session1->id)->update(['closed_at' => $day1->setTime(18, 0)]);

        $session2 = $cash->open($register->id, '7540', $manager->id);
        DB::table('cash_sessions')->where('id', $session2->id)->update(['opened_at' => $day2->setTime(9, 0)]);

        $sale2 = $this->actingAs($manager)
            ->postJson(route('pos.store'), $this->salePayload($locationId, [
                'payment_method' => 'cash',
                'cash_received' => '5000',
                'lines' => [[
                    'product_sku' => null,
                    'description' => 'Day 2 Item',
                    'quantity' => '3',
                    'unit_price' => '1000',
                    'vat_rate_code' => 'standard',
                ]],
            ]))
            ->assertCreated();

        $sale2Id = (int) $sale2->json('sale.id');
        $sale2LineId = (int) $sale2->json('sale.lines.0.id');

        $this->actingAs($manager)
            ->postJson(route('pos.returns.store', ['sale' => $sale2Id]), [
                'refund_method' => 'cash',
                'lines' => [[
                    'sale_line_id' => $sale2LineId,
                    'quantity' => '1',
                ]],
            ])
            ->assertCreated();

        $preview = $this->app->make(DailyClosingService::class)->preview($day1, $day2, $locationId);

        $this->assertSame(2, $preview->salesCount);
        $this->assertSame(1, $preview->returnsCount);
        $this->assertSame(6350, $preview->salesGrossTotal);
        $this->assertSame(1270, $preview->returnsGrossTotal);
        $this->assertSame(5080, $preview->grossTotal);
        $this->assertSame(2, $preview->cashSummary->sessionCount);
        $this->assertSame(1, $preview->cashSummary->openSessionCount);
        $this->assertSame(1, $preview->cashSummary->closedSessionCount);
        $this->assertSame(5000, $preview->cashSummary->openingFloatTotal);
        $this->assertSame(6350, $preview->cashSummary->cashSalesTotal);
        $this->assertSame(1270, $preview->cashSummary->cashOutTotal);
        $this->assertSame(10080, $preview->cashSummary->expectedCashTotal);

        $this->actingAs($manager)
            ->getJson(route('pos.closings.index', [
                'from' => $day1->toDateString(),
                'to' => $day2->toDateString(),
                'location_id' => $locationId,
            ]))
            ->assertOk()
            ->assertJsonPath('preview.cash_summary.cash_sales_total', 6350)
            ->assertJsonPath('preview.cash_summary.cash_out_total', 1270)
            ->assertJsonPath('preview.cash_summary.expected_cash_total', 10080);
    }

    public function test_concurrent_unique_constraint_violation_on_close_returns_422(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        DailyClosing::creating(static function (): void {
            throw new UniqueConstraintViolationException('mariadb', 'insert into pos_daily_closings ...', [], new RuntimeException('Duplicate entry'));
        });

        try {
            $this->actingAs($manager)
                ->postJson(route('pos.closings.store'), ['date' => $this->tenantToday()->subDay()->toDateString()])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('date');
        } finally {
            DailyClosing::flushEventListeners();
        }
    }
}
