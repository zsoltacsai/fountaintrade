<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Tests\Returns;

use Carbon\CarbonImmutable;
use FountainTrade\Cash\Contracts\CashBook;
use FountainTrade\Cash\Contracts\CashMovementType;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use FountainTrade\Pos\Contracts\ReturnDirectory;
use FountainTrade\Pos\Models\Sale;
use FountainTrade\Pos\Models\SaleReturn;
use FountainTrade\Pos\Tests\Concerns\InteractsWithPosTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ReturnManagementTest extends TestCase
{
    use InteractsWithPosTenants;
    use RefreshDatabase;

    public function test_partial_return_restores_stock_decreases_cash_and_logs_audit(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $productId = $this->createProduct($tenantId, ['sku' => 'TEA-100', 'name' => 'Green Tea']);
        $this->setStock($tenantId, $locationId, $productId, '10');
        $this->actAsTenant($tenantId);

        $cash = $this->app->make(CashBook::class);
        $this->actingAs($manager);
        $register = $cash->createRegister($locationId, 'Desk 1', 'HUF', $manager->id);
        $session = $cash->open($register->id, '5000', $manager->id);

        $saleResponse = $this->actingAs($manager)
            ->postJson(route('pos.store'), $this->salePayload($locationId, [
                'payment_method' => 'cash',
                'cash_received' => '5000',
                'lines' => [[
                    'product_sku' => 'TEA-100',
                    'description' => '',
                    'quantity' => '3',
                    'unit_price' => '1000',
                    'vat_rate_code' => 'standard',
                ]],
            ]))
            ->assertCreated();

        $saleId = (int) $saleResponse->json('sale.id');
        $saleLineId = (int) $saleResponse->json('sale.lines.0.id');

        $this->assertSame('7.000', (string) DB::table('inventory_stock_levels')->where('product_id', $productId)->value('quantity'));
        $this->assertSame(8810, (int) DB::table('cash_sessions')->where('id', $session->id)->value('expected_cash'));

        $this->actingAs($manager)
            ->postJson(route('pos.returns.store', ['sale' => $saleId]), [
                'refund_method' => 'cash',
                'reason' => 'Customer changed mind',
                'lines' => [[
                    'sale_line_id' => $saleLineId,
                    'quantity' => '1',
                ]],
            ])
            ->assertCreated()
            ->assertJsonPath('return.type', 'partial')
            ->assertJsonPath('return.net_total', 1000)
            ->assertJsonPath('return.vat_total', 270)
            ->assertJsonPath('return.gross_total', 1270);

        $this->assertSame('8.000', (string) DB::table('inventory_stock_levels')->where('product_id', $productId)->value('quantity'));
        $this->assertSame(7540, (int) DB::table('cash_sessions')->where('id', $session->id)->value('expected_cash'));
        $this->assertSame(1, DB::table('cash_movements')->where('session_id', $session->id)->where('type', CashMovementType::Out->value)->count());
        $this->assertDatabaseHas('pos_return_lines', [
            'return_id' => DB::table('pos_returns')->value('id'),
            'vat_rate_code' => 'standard',
            'vat_treatment' => 'standard',
        ]);

        $this->assertDatabaseHas('core_audit_logs', [
            'action' => 'pos.sale.returned',
            'tenant_id' => $tenantId,
            'subject_type' => 'pos_return',
            'actor_id' => $manager->id,
        ]);

        $directory = $this->app->make(ReturnDirectory::class);
        $this->assertCount(1, $directory->forSale($saleId));
        $this->assertCount(1, $directory->between(CarbonImmutable::today(), CarbonImmutable::today()));
        $this->assertNotNull($directory->find($directory->forSale($saleId)[0]->id));
    }

    public function test_multiple_partial_returns_sum_to_exact_original_line_totals_without_rounding_drift(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $saleResponse = $this->actingAs($manager)
            ->postJson(route('pos.store'), $this->salePayload($locationId, [
                'payment_method' => 'card',
                'cash_received' => null,
                'lines' => [[
                    'product_sku' => null,
                    'description' => 'Bulk item',
                    'quantity' => '3',
                    'unit_price' => '33.33',
                    'vat_rate_code' => 'standard',
                ]],
            ]))
            ->assertCreated();

        $saleId = (int) $saleResponse->json('sale.id');
        $lineId = (int) $saleResponse->json('sale.lines.0.id');
        $origNet = (int) $saleResponse->json('sale.net_total');
        $origVat = (int) $saleResponse->json('sale.vat_total');
        $origGross = (int) $saleResponse->json('sale.gross_total');

        $sumNet = 0;
        $sumVat = 0;
        $sumGross = 0;

        for ($i = 0; $i < 3; $i++) {
            $ret = $this->actingAs($manager)
                ->postJson(route('pos.returns.store', ['sale' => $saleId]), [
                    'refund_method' => 'card',
                    'lines' => [[
                        'sale_line_id' => $lineId,
                        'quantity' => '1',
                    ]],
                ])
                ->assertCreated();

            $net = (int) $ret->json('return.net_total');
            $vat = (int) $ret->json('return.vat_total');
            $gross = (int) $ret->json('return.gross_total');
            $this->assertSame($net + $vat, $gross);

            $sumNet += $net;
            $sumVat += $vat;
            $sumGross += $gross;
        }

        $this->assertSame($origNet, $sumNet);
        $this->assertSame($origVat, $sumVat);
        $this->assertSame($origGross, $sumGross);
    }

    public function test_excess_return_quantity_and_double_storno_are_rejected(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $productId = $this->createProduct($tenantId, ['sku' => 'MUG-1']);
        $this->setStock($tenantId, $locationId, $productId, '5');
        $this->actAsTenant($tenantId);

        $saleResponse = $this->actingAs($manager)
            ->postJson(route('pos.store'), $this->salePayload($locationId, [
                'payment_method' => 'card',
                'cash_received' => null,
                'lines' => [[
                    'product_sku' => 'MUG-1',
                    'description' => '',
                    'quantity' => '2',
                    'unit_price' => '1000',
                    'vat_rate_code' => 'standard',
                ]],
            ]))
            ->assertCreated();

        $saleId = (int) $saleResponse->json('sale.id');
        $lineId = (int) $saleResponse->json('sale.lines.0.id');

        $this->actingAs($manager)
            ->postJson(route('pos.returns.store', ['sale' => $saleId]), [
                'lines' => [[
                    'sale_line_id' => $lineId,
                    'quantity' => '3',
                ]],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('lines');

        $this->actingAs($manager)
            ->postJson(route('pos.returns.storno', ['sale' => $saleId]), [
                'reason' => 'Full cancel',
            ])
            ->assertCreated()
            ->assertJsonPath('return.type', 'storno')
            ->assertJsonPath('return.gross_total', 2540);

        $this->assertSame('5.000', (string) DB::table('inventory_stock_levels')->where('product_id', $productId)->value('quantity'));

        $this->actingAs($manager)
            ->postJson(route('pos.returns.storno', ['sale' => $saleId]), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('sale');

        $this->actingAs($manager)
            ->postJson(route('pos.returns.store', ['sale' => $saleId]), [
                'lines' => [[
                    'sale_line_id' => $lineId,
                    'quantity' => '1',
                ]],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('lines');
    }

    public function test_insufficient_cash_in_drawer_rolls_back_the_entire_return_transaction(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $productId = $this->createProduct($tenantId, ['sku' => 'BEAN-1']);
        $this->setStock($tenantId, $locationId, $productId, '5');
        $this->actAsTenant($tenantId);

        $cash = $this->app->make(CashBook::class);
        $this->actingAs($manager);
        $register = $cash->createRegister($locationId, 'Main', 'HUF', $manager->id);
        $session = $cash->open($register->id, '0', $manager->id);

        $saleResponse = $this->actingAs($manager)
            ->postJson(route('pos.store'), $this->salePayload($locationId, [
                'payment_method' => 'cash',
                'cash_received' => '2000',
                'lines' => [[
                    'product_sku' => 'BEAN-1',
                    'description' => '',
                    'quantity' => '1',
                    'unit_price' => '1000',
                    'vat_rate_code' => 'standard',
                ]],
            ]))
            ->assertCreated();

        $saleId = (int) $saleResponse->json('sale.id');
        $cash->recordMovement($session->id, CashMovementType::Out, '1000', 'Bank drop', $manager->id);

        $this->assertSame(270, (int) DB::table('cash_sessions')->where('id', $session->id)->value('expected_cash'));
        $this->assertSame('4.000', (string) DB::table('inventory_stock_levels')->where('product_id', $productId)->value('quantity'));

        $this->actingAs($manager)
            ->postJson(route('pos.returns.storno', ['sale' => $saleId]), [
                'refund_method' => 'cash',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('refund');

        $this->assertSame(0, SaleReturn::withoutTenantScope()->count());
        $this->assertSame(0, DB::table('pos_return_lines')->count());
        $this->assertSame('4.000', (string) DB::table('inventory_stock_levels')->where('product_id', $productId)->value('quantity'));
        $this->assertSame(1, DB::table('inventory_stock_movements')->where('product_id', $productId)->count());
        $this->assertSame(270, (int) DB::table('cash_sessions')->where('id', $session->id)->value('expected_cash'));
        $this->assertSame(0, DB::table('core_audit_logs')->where('action', 'pos.sale.returned')->count());
    }

    public function test_return_is_tenant_isolated_and_contract_requires_context(): void
    {
        [$tenantA, $managerA] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB, $managerB] = $this->tenantWithMember(SystemRole::Manager);
        $locationB = $this->createLocation($tenantB);
        $this->actAsTenant($tenantB);

        $this->actingAs($managerB)
            ->postJson(route('pos.store'), $this->salePayload($locationB, [
                'payment_method' => 'card',
                'cash_received' => null,
            ]))
            ->assertCreated();

        $foreignSale = Sale::withoutTenantScope()->with('lines')->firstOrFail();

        $this->actAsTenant($tenantA);

        $this->actingAs($managerA)
            ->postJson(route('pos.returns.storno', ['sale' => $foreignSale->id]), [])
            ->assertNotFound();

        $this->actingAs($managerA)
            ->postJson(route('pos.returns.store', ['sale' => $foreignSale->id]), [
                'lines' => [[
                    'sale_line_id' => $foreignSale->lines->firstOrFail()->id,
                    'quantity' => '1',
                ]],
            ])
            ->assertNotFound();

        $this->assertSame(0, SaleReturn::withoutTenantScope()->count());

        $directory = $this->app->make(ReturnDirectory::class);
        $this->app->make(ManagesTenantContext::class)->clear();

        $this->expectException(MissingTenantContext::class);
        $directory->forSale($foreignSale->id);
    }
}
