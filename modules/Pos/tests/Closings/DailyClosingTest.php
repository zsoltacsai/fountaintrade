<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Tests\Closings;

use Carbon\CarbonImmutable;
use FountainTrade\Cash\Contracts\CashBook;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use FountainTrade\Pos\Contracts\DailyClosingDirectory;
use FountainTrade\Pos\Models\DailyClosing;
use FountainTrade\Pos\Tests\Concerns\InteractsWithPosTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class DailyClosingTest extends TestCase
{
    use InteractsWithPosTenants;
    use RefreshDatabase;

    public function test_daily_closing_computes_vat_breakdown_payment_breakdown_and_cash_summary_with_returns(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $cash = $this->app->make(CashBook::class);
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
                        'vat_rate_bp' => 2700,
                    ],
                    [
                        'product_sku' => null,
                        'description' => 'Book 5%',
                        'quantity' => '1',
                        'unit_price' => '2000',
                        'vat_rate_bp' => 500,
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
                    'vat_rate_bp' => 0,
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

        $today = CarbonImmutable::today()->toDateString();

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
        $this->assertCount(1, $directory->between(CarbonImmutable::today(), CarbonImmutable::today()));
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
            ->postJson(route('pos.closings.store'), ['date' => CarbonImmutable::today()->toDateString()])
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
}
