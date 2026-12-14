<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Tests\Orders;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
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

    public function test_the_main_flow_keeps_the_ledger_exact_over_partial_completions_a_failure_a_retry_and_a_reversal(): void
    {
        $bom = (int) $this->as()->postJson(route('manufacturing.boms.store'), $this->bomPayload('BREAD', [
            'output_quantity' => '3',
            'valid_from' => '2026-01-01',
            'lines' => [['component_sku' => 'FLOUR', 'quantity' => '1'], ['component_sku' => 'WATER', 'quantity' => '0.5']],
        ]))->assertCreated()->json('bom.id');
        $this->as()->putJson(route('manufacturing.boms.operations.update', $bom), ['operations' => [['name' => 'Mix', 'planned_minutes' => 10], ['name' => 'Bake', 'planned_minutes' => 40]]])->assertOk();
        $this->as()->postJson(route('manufacturing.boms.activate', $bom))->assertOk();

        $this->receive('FLOUR', '2', 'F-1');
        $this->receive('WATER', '20', 'W-1');
        $order = (int) $this->as()->postJson(route('manufacturing.orders.store'), ['product_sku' => 'BREAD', 'location_id' => $this->locationId, 'planned_quantity' => '10'])->assertCreated()->json('order.id');
        $this->as()->postJson(route('manufacturing.orders.release', $order))->assertOk();

        $this->as()->getJson(route('manufacturing.shortages.index'))->assertOk()->assertJsonCount(1, 'lines')
            ->assertJsonPath('lines.0.product.sku', 'FLOUR')->assertJsonPath('lines.0.required_quantity', '3.334')->assertJsonPath('lines.0.shortage_quantity', '1.334');

        $movements = $this->movementCount();
        $this->complete($order, 'main-flow-0', ['good_quantity' => '8'])->assertJsonValidationErrors('components');
        $this->assertSame($movements, $this->movementCount());
        $this->assertLedger('FLOUR', '2.000');
        $this->assertLedger('WATER', '20.000');

        $this->receive('FLOUR', '18', 'F-2');
        $this->as()->getJson(route('manufacturing.shortages.index'))->assertOk()->assertJsonCount(0, 'lines');

        $show = $this->as()->getJson(route('manufacturing.orders.show', $order))->assertOk()->assertJsonCount(2, 'operations');
        $operation = (int) $show->json('operations.0.id');
        $this->as()->postJson(route('manufacturing.orders.operations.start', [$order, $operation]))->assertOk();
        $this->as()->postJson(route('manufacturing.orders.operations.finish', [$order, $operation]), ['actual_minutes' => 12])->assertOk()->assertJsonPath('operation.status', 'done');

        $steps = [
            ['key' => 'main-flow-1', 'good' => '1', 'scrap' => '0', 'flour' => '19.666', 'water' => '19.833', 'bread' => '1.000', 'rate' => '0.00', 'flourConsumed' => '0.334', 'waterConsumed' => '0.167'],
            ['key' => 'main-flow-2', 'good' => '1', 'scrap' => '1', 'flour' => '18.999', 'water' => '19.499', 'bread' => '2.000', 'rate' => '33.33', 'flourConsumed' => '1.001', 'waterConsumed' => '0.501'],
            ['key' => 'main-flow-3', 'good' => '2', 'scrap' => '0', 'flour' => '18.333', 'water' => '19.166', 'bread' => '4.000', 'rate' => '20.00', 'flourConsumed' => '1.667', 'waterConsumed' => '0.834'],
            ['key' => 'main-flow-4', 'good' => '2', 'scrap' => '0', 'flour' => '17.666', 'water' => '18.833', 'bread' => '6.000', 'rate' => '14.29', 'flourConsumed' => '2.334', 'waterConsumed' => '1.167'],
        ];
        $completions = [];

        foreach ($steps as $step) {
            $payload = ['good_quantity' => $step['good'], 'scrap_quantity' => $step['scrap'], 'lot_number' => 'B-'.substr($step['key'], -1)];
            $completions[$step['key']] = (int) $this->complete($order, $step['key'], $payload)->assertCreated()->json('completion.id');

            $this->assertLedger('FLOUR', $step['flour']);
            $this->assertLedger('WATER', $step['water']);
            $this->assertLedger('BREAD', $step['bread']);
            $this->report('yield')->assertJsonPath('rows.0.scrap_rate_percent', $step['rate']);
            $this->assertConsumed('FLOUR', $step['flourConsumed']);
            $this->assertConsumed('WATER', $step['waterConsumed']);
        }

        $afterSteps = $this->movementCount();
        $this->assertSame($completions['main-flow-2'], (int) $this->complete($order, 'main-flow-2', ['good_quantity' => '1', 'scrap_quantity' => '1', 'lot_number' => 'B-2'])->json('completion.id'));
        $this->assertSame($afterSteps, $this->movementCount());
        $this->assertLedger('FLOUR', '17.666');

        $this->as()->postJson(route('manufacturing.orders.quality-checks.store', $order), ['operation_key' => 'main-flow-qc', 'completion_id' => $completions['main-flow-4'], 'inspected_quantity' => '2', 'accepted_quantity' => '2', 'rejected_quantity' => '0'])->assertCreated();
        $this->as()->getJson(route('manufacturing.orders.show', $order))->assertOk()->assertJsonCount(1, 'quality_checks');
        $this->report('log')->assertJsonCount(4, 'rows');
        $this->report('cost')->assertOk();
        $this->report('trace', ['lot' => 'B-4'])->assertOk();

        $this->as()->postJson(route('manufacturing.orders.reverse', [$order, $completions['main-flow-2']]), ['operation_key' => 'main-flow-rev', 'reason' => 'mistake'])->assertCreated();
        $this->assertLedger('FLOUR', '18.333');
        $this->assertLedger('WATER', '19.167');
        $this->assertLedger('BREAD', '5.000');
        $this->assertConsumed('FLOUR', '1.667');
        $this->assertConsumed('WATER', '0.833');
        $this->report('yield')->assertJsonPath('rows.0.good_quantity', '5.000')->assertJsonPath('rows.0.scrap_rate_percent', '0.00');

        $afterReversal = $this->movementCount();
        $this->as()->postJson(route('manufacturing.orders.reverse', [$order, $completions['main-flow-2']]), ['operation_key' => 'main-flow-rev', 'reason' => 'mistake'])->assertSuccessful();
        $this->assertSame($afterReversal, $this->movementCount());
        $this->assertLedger('FLOUR', '18.333');
    }

    public function test_the_main_flow_refuses_unauthorized_roles_disabled_flags_and_other_tenants(): void
    {
        $this->createBomAndOrder();
        $order = (int) DB::table('manufacturing_orders')->value('id');
        $cashier = $this->addMember($this->tenantId, SystemRole::Cashier);

        $this->actingAs($cashier)->postJson(route('manufacturing.orders.complete', $order), ['operation_key' => 'neg-flow-1', 'good_quantity' => '1'])->assertForbidden();
        $this->actingAs($cashier)->postJson(route('manufacturing.orders.reverse', [$order, 1]), ['operation_key' => 'neg-flow-2', 'reason' => 'x'])->assertForbidden();
        $this->actingAs($cashier)->getJson(route('manufacturing.shortages.index'))->assertForbidden();

        [$otherId, $other] = $this->tenantWithMember();
        $this->actAsTenant($otherId);
        $this->actingAs($other)->getJson(route('manufacturing.orders.show', $order))->assertNotFound();
        $this->actingAs($other)->postJson(route('manufacturing.orders.complete', $order), ['operation_key' => 'neg-flow-3', 'good_quantity' => '1'])->assertNotFound();

        $this->actAsTenant($this->tenantId);
        $this->disableFeature('manufacturing.orders');
        $this->as()->getJson(route('manufacturing.orders.show', $order))->assertNotFound();
        $this->as()->postJson(route('manufacturing.orders.complete', $order), ['operation_key' => 'neg-flow-4', 'good_quantity' => '1'])->assertNotFound();
        $this->assertSame(0, DB::table('manufacturing_completions')->count());
    }

    private function createBomAndOrder(): void
    {
        $bom = (int) $this->as()->postJson(route('manufacturing.boms.store'), $this->bomPayload('BREAD', ['output_quantity' => '1', 'valid_from' => '2026-01-01', 'lines' => [['component_sku' => 'FLOUR', 'quantity' => '1']]]))->assertCreated()->json('bom.id');
        $this->as()->postJson(route('manufacturing.boms.activate', $bom))->assertOk();
        $this->receive('FLOUR', '10', 'F-1');
        $order = (int) $this->as()->postJson(route('manufacturing.orders.store'), ['product_sku' => 'BREAD', 'location_id' => $this->locationId, 'planned_quantity' => '5'])->assertCreated()->json('order.id');
        $this->as()->postJson(route('manufacturing.orders.release', $order))->assertOk();
    }

    private function as(): static
    {
        return $this->actingAs($this->owner);
    }

    /**
     * @param  array<string, string>  $payload
     * @return TestResponse<JsonResponse>
     */
    private function complete(int $order, string $key, array $payload): TestResponse
    {
        return $this->as()->postJson(route('manufacturing.orders.complete', $order), ['operation_key' => $key] + $payload);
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

    private function movementCount(): int
    {
        return DB::table('inventory_stock_movements')->count();
    }

    private function assertLedger(string $sku, string $expected): void
    {
        $productId = $this->productId($sku);
        $sum = '0.000';

        foreach (DB::table('inventory_stock_movements')->where('location_id', $this->locationId)->where('product_id', $productId)->pluck('quantity') as $quantity) {
            /** @var numeric-string $amount */
            $amount = (string) $quantity;
            $sum = bcadd($sum, $amount, 3);
        }

        $level = $this->app->make(StockLedger::class)->level($this->locationId, $productId);

        $this->assertSame($expected, $sum, $sku.' ledger sum');
        /** @var numeric-string $current */
        $current = $level === null ? '0' : (string) $level->quantity;
        $this->assertSame($expected, bcadd($current, '0', 3), $sku.' stock level');
    }

    private function assertConsumed(string $sku, string $expected): void
    {
        $rows = array_values(array_filter($this->report('consumption')->json('rows'), static fn (array $row): bool => $row['product_sku'] === $sku));

        $this->assertCount(1, $rows);
        $this->assertSame($expected, $rows[0]['consumed_quantity'], $sku.' consumed');
    }

    private function productId(string $sku): int
    {
        return (int) DB::table('catalog_products')->where('sku', $sku)->value('id');
    }
}
