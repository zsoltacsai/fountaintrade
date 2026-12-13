<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Tests\Orders;

use App\Models\User;
use FountainTrade\Inventory\Contracts\StockLedger;
use FountainTrade\Inventory\Contracts\StockLotQuantity;
use FountainTrade\Inventory\Contracts\StockMovementInput;
use FountainTrade\Inventory\Contracts\StockMovementReason;
use FountainTrade\Manufacturing\Tests\Concerns\InteractsWithManufacturingTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

final class MainFlowTest extends TestCase
{
    use InteractsWithManufacturingTenants;
    use RefreshDatabase;

    private int $tenantId;

    private User $owner;

    private int $locationId;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['manufacturing.boms', 'manufacturing.orders', 'manufacturing.costing', 'manufacturing.purchase-suggestions', 'manufacturing.routing'] as $flag) {
            $this->enableFeature($flag);
        }

        [$this->tenantId, $this->owner] = $this->tenantWithMember();
        $this->actAsTenant($this->tenantId);
        $this->locationId = $this->createLocation($this->tenantId);
        $this->createProduct($this->tenantId, 'BREAD', 'finished_good');
        $this->createProduct($this->tenantId, 'FLOUR');
        $this->createProduct($this->tenantId, 'WATER');
        DB::table('catalog_products')->where('sku', 'FLOUR')->update(['purchase_price_net' => 100, 'price_currency' => 'HUF']);
        DB::table('catalog_products')->where('sku', 'WATER')->update(['purchase_price_net' => 50, 'price_currency' => 'HUF']);
    }

    public function test_the_main_flow_runs_from_the_bill_of_materials_to_the_reversal_and_keeps_the_stock_consistent(): void
    {
        $bom = (int) $this->as()->postJson(route('manufacturing.boms.store'), $this->bomPayload('BREAD', [
            'output_quantity' => '1',
            'valid_from' => '2026-01-01',
            'lines' => [['component_sku' => 'FLOUR', 'quantity' => '2'], ['component_sku' => 'WATER', 'quantity' => '1']],
        ]))->assertCreated()->json('bom.id');
        $this->as()->putJson(route('manufacturing.boms.operations.update', $bom), ['operations' => [['name' => 'Mix', 'planned_minutes' => 10], ['name' => 'Bake', 'planned_minutes' => 40]]])->assertOk();
        $this->as()->postJson(route('manufacturing.boms.activate', $bom))->assertOk();
        $this->as()->getJson(route('manufacturing.boms.cost', $bom))->assertOk()->assertJsonPath('cost.total', 250);

        $this->receive('FLOUR', '15', 'F-1');
        $this->receive('WATER', '100', 'W-1');
        $order = (int) $this->as()->postJson(route('manufacturing.orders.store'), ['product_sku' => 'BREAD', 'location_id' => $this->locationId, 'planned_quantity' => '10'])->assertCreated()->json('order.id');
        $this->as()->postJson(route('manufacturing.orders.release', $order))->assertOk();

        $this->as()->getJson(route('manufacturing.shortages.index'))->assertOk()->assertJsonCount(1, 'lines')
            ->assertJsonPath('lines.0.product.sku', 'FLOUR')->assertJsonPath('lines.0.shortage_quantity', '5.000');
        $this->as()->postJson(route('manufacturing.orders.complete', $order), ['operation_key' => 'main-flow-0', 'good_quantity' => '8'])->assertJsonValidationErrors('components');

        $this->receive('FLOUR', '10', 'F-2');
        $this->as()->getJson(route('manufacturing.shortages.index'))->assertOk()->assertJsonCount(0, 'lines');

        $show = $this->as()->getJson(route('manufacturing.orders.show', $order))->assertOk()->assertJsonCount(2, 'operations');
        $operation = (int) $show->json('operations.0.id');
        $this->as()->postJson(route('manufacturing.orders.operations.start', [$order, $operation]))->assertOk();
        $this->as()->postJson(route('manufacturing.orders.operations.finish', [$order, $operation]), ['actual_minutes' => 12])->assertOk()->assertJsonPath('operation.status', 'done');

        $completion = (int) $this->as()->postJson(route('manufacturing.orders.complete', $order), ['operation_key' => 'main-flow-1', 'good_quantity' => '6', 'scrap_quantity' => '1', 'lot_number' => 'B-1'])
            ->assertCreated()->json('completion.id');
        $this->assertStock('FLOUR', 11.0);
        $this->assertStock('WATER', 93.0);
        $this->assertStock('BREAD', 6.0);

        $this->as()->postJson(route('manufacturing.orders.quality-checks.store', $order), ['operation_key' => 'main-flow-qc', 'completion_id' => $completion, 'inspected_quantity' => '6', 'accepted_quantity' => '5', 'rejected_quantity' => '1'])->assertCreated();
        $this->as()->getJson(route('manufacturing.orders.show', $order))->assertOk()->assertJsonPath('costs.total', 1750)->assertJsonCount(1, 'quality_checks');

        $this->report('log')->assertJsonCount(1, 'rows')->assertJsonPath('rows.0.good_quantity', '6.000')->assertJsonPath('rows.0.total_cost', 1750);
        $this->report('yield')->assertJsonPath('rows.0.scrap_rate_percent', '14.29');
        $this->report('consumption')->assertOk();
        $this->report('cost')->assertJsonPath('rows.0.material_cost', 1750);
        $this->report('trace', ['lot' => 'B-1'])->assertOk();

        $this->as()->postJson(route('manufacturing.orders.reverse', [$order, $completion]), ['operation_key' => 'main-flow-rev', 'reason' => 'mistake'])->assertCreated();
        $this->assertStock('FLOUR', 25.0);
        $this->assertStock('WATER', 100.0);
        $this->assertStock('BREAD', 0.0);
        $this->report('yield')->assertJsonPath('rows.0.good_quantity', '0.000');
        $this->report('consumption')->assertJsonPath('rows.0.consumed_quantity', '0.000');
    }

    private function as(): static
    {
        return $this->actingAs($this->owner);
    }

    /**
     * @param  array<string, string>  $query
     * @return TestResponse<JsonResponse>
     */
    private function report(string $report, array $query = []): TestResponse
    {
        return $this->as()->getJson(route('manufacturing.reports.show', ['report' => $report] + $query))->assertOk();
    }

    private function receive(string $sku, string $quantity, string $lot): void
    {
        $this->app->make(StockLedger::class)->record(new StockMovementInput(
            locationId: $this->locationId,
            productId: $this->productId($sku),
            quantity: $quantity,
            reason: StockMovementReason::Receipt,
            lots: [new StockLotQuantity($lot, null, $quantity)],
        ));
    }

    private function assertStock(string $sku, float $expected): void
    {
        $level = $this->app->make(StockLedger::class)->level($this->locationId, $this->productId($sku));

        $this->assertEqualsWithDelta($expected, $level === null ? 0.0 : (float) $level->quantity, 0.0005, $sku);
    }

    private function productId(string $sku): int
    {
        return (int) DB::table('catalog_products')->where('sku', $sku)->value('id');
    }
}
