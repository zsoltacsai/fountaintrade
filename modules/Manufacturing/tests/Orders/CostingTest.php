<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Tests\Orders;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Inventory\Contracts\StockLedger;
use FountainTrade\Inventory\Contracts\StockMovementInput;
use FountainTrade\Inventory\Contracts\StockMovementReason;
use FountainTrade\Manufacturing\Contracts\InvalidProduction;
use FountainTrade\Manufacturing\Costing\CatalogComponentCostSource;
use FountainTrade\Manufacturing\Costing\CostEstimator;
use FountainTrade\Manufacturing\Costing\RateSnapshotBackfill;
use FountainTrade\Manufacturing\Models\Bom;
use FountainTrade\Manufacturing\Settings\ManufacturingMode;
use FountainTrade\Manufacturing\Settings\ManufacturingSettingsData;
use FountainTrade\Manufacturing\Settings\SettingsStore;
use FountainTrade\Manufacturing\Tests\Concerns\InteractsWithManufacturingTenants;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

final class CostingTest extends TestCase
{
    use InteractsWithManufacturingTenants;
    use RefreshDatabase;

    private int $tenantId;

    private User $owner;

    private int $locationId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableFeature('manufacturing.boms');
        $this->enableFeature('manufacturing.orders');
        $this->enableFeature('manufacturing.costing');
        [$this->tenantId, $this->owner] = $this->tenantWithMember();
        $this->actAsTenant($this->tenantId);
        $this->locationId = $this->createLocation($this->tenantId);

        foreach (['BREAD' => 'finished_good', 'CRUST' => 'finished_good', 'FLOUR' => 'raw_material', 'YEAST' => 'raw_material'] as $sku => $type) {
            $this->createProduct($this->tenantId, $sku, $type);
        }

        $this->price('FLOUR', 400);
        $this->price('YEAST', 20_000);
        $this->actingAs($this->owner);
        $this->app->make(SettingsStore::class)->update(new ManufacturingSettingsData(ManufacturingMode::Simple, null, 0, 6_000, 2_000), null);
    }

    public function test_a_completion_stores_a_cost_snapshot_with_material_labor_and_overhead(): void
    {
        $this->activate($this->bom());
        $this->stock();
        $id = $this->releasedOrder();

        $response = $this->complete($id, ['good_quantity' => '10'])->assertCreated();

        $response->assertJsonPath('completion.costs.material', 1800)->assertJsonPath('completion.costs.labor', 15_500)->assertJsonPath('completion.costs.overhead', 5_250)
            ->assertJsonPath('completion.costs.unit_cost', '2255.0000')->assertJsonPath('completion.costs.incomplete', false)->assertJsonPath('completion.costs.currency', 'HUF');
        $order = DB::table('manufacturing_orders')->where('id', $id)->first();
        $this->assertSame([1800, 15_500, 5_250], [(int) $order->material_cost, (int) $order->labor_cost, (int) $order->overhead_cost]);

        $this->price('FLOUR', 9_999);
        $this->assertSame(1800, (int) DB::table('manufacturing_completions')->value('material_cost'));
    }

    public function test_a_component_without_a_price_makes_the_cost_incomplete_instead_of_zero(): void
    {
        $this->activate($this->bom());
        $this->stock();
        DB::table('catalog_products')->where('sku', 'YEAST')->update(['purchase_price_net' => null]);
        $id = $this->releasedOrder();

        $this->complete($id, ['good_quantity' => '10'])->assertCreated()->assertJsonPath('completion.costs.material', 1100)->assertJsonPath('completion.costs.incomplete', true);
        $this->assertSame(1, (int) DB::table('manufacturing_orders')->where('id', $id)->value('cost_incomplete'));
    }

    public function test_by_product_credit_lowers_the_main_product_unit_cost(): void
    {
        $this->activate($this->bom(['outputs' => [['sku' => 'CRUST', 'quantity' => '1', 'cost_share_percent' => '20']]]));
        $this->stock();
        $id = $this->releasedOrder();

        $this->complete($id, ['good_quantity' => '10'])->assertCreated()->assertJsonPath('completion.costs.by_product_credit', 4_510)->assertJsonPath('completion.costs.unit_cost', '1804.0000');
    }

    public function test_a_reversal_turns_the_costs_around_and_the_order_totals_return_to_zero(): void
    {
        $this->activate($this->bom());
        $this->stock();
        $id = $this->releasedOrder();
        $completion = (int) $this->complete($id, ['good_quantity' => '4'])->assertCreated()->json('completion.id');

        $this->actingAs($this->owner)->postJson(route('manufacturing.orders.reverse', [$id, $completion]), ['operation_key' => 'rev-cost-0001', 'reason' => 'x'])->assertCreated()
            ->assertJsonPath('completion.costs.material', -DB::table('manufacturing_completions')->where('id', $completion)->value('material_cost'));

        $order = DB::table('manufacturing_orders')->where('id', $id)->first();
        $this->assertSame([0, 0, 0], [(int) $order->material_cost, (int) $order->labor_cost, (int) $order->overhead_cost]);
    }

    public function test_the_order_detail_and_the_bom_estimate_show_planned_and_actual_costs_only_with_the_permission(): void
    {
        $bom = $this->bom();
        $this->activate($bom);
        $this->stock();
        $id = $this->releasedOrder();
        $this->complete($id, ['good_quantity' => '10'])->assertCreated();

        $this->actingAs($this->owner)->getJson(route('manufacturing.orders.show', $id))->assertOk()
            ->assertJsonPath('costs.total', 22_550)->assertJsonPath('planned_costs.total', 22_550)->assertJsonPath('planned_costs.estimate', true);
        $this->actingAs($this->owner)->getJson(route('manufacturing.boms.cost', $bom))->assertOk()->assertJsonPath('cost.total', 4_510)->assertJsonPath('cost.unit_cost', '2255.0000');
        $cashier = $this->addMember($this->tenantId, SystemRole::Cashier);
        $this->actingAs($cashier)->getJson(route('manufacturing.boms.cost', $bom))->assertForbidden();
    }

    public function test_costs_are_not_recorded_or_shown_while_the_costing_flag_is_off(): void
    {
        $bom = $this->bom();
        $this->activate($bom);
        $this->stock();
        $id = $this->releasedOrder();
        $this->disableFeature('manufacturing.costing');

        $response = $this->complete($id, ['good_quantity' => '10'])->assertCreated();

        $this->assertNull($response->json('completion.costs'));
        $this->assertSame('none', DB::table('manufacturing_completions')->value('cost_source'));
        $this->assertSame(0, (int) DB::table('manufacturing_completions')->value('labor_cost'));
        $this->actingAs($this->owner)->getJson(route('manufacturing.boms.show', $bom))->assertOk()->assertJsonMissingPath('bom.labor_minutes');
    }

    public function test_saving_a_bom_without_the_cost_permission_keeps_the_stored_cost_fields(): void
    {
        $bom = $this->bom();
        $this->disableFeature('manufacturing.costing');

        $this->actingAs($this->owner)->putJson(route('manufacturing.boms.update', $bom), $this->payload(['labor_minutes' => 999, 'name' => 'Renamed']))->assertOk();

        $this->assertSame(30, (int) DB::table('manufacturing_boms')->where('id', $bom)->value('labor_minutes'));
        $this->assertSame('Renamed', DB::table('manufacturing_boms')->where('id', $bom)->value('name'));
    }

    public function test_labor_and_overhead_round_cumulatively_across_partial_completions(): void
    {
        $this->activate($this->bom(['overhead_cost_fixed' => 51]));
        $this->stock();
        $id = $this->releasedOrder();

        foreach ([1, 2, 3] as $count) {
            $this->complete($id, ['good_quantity' => '1'])->assertCreated();
            $expected = [526, 1051, 1577][$count - 1];
            $this->assertSame($expected, (int) DB::table('manufacturing_orders')->where('id', $id)->value('overhead_cost'));
        }
    }

    public function test_the_cost_calculator_refuses_to_run_when_the_costing_flag_is_off(): void
    {
        $bom = Bom::query()->findOrFail($this->bom());
        $this->disableFeature('manufacturing.costing');

        try {
            $this->app->make(CostEstimator::class)->estimate($bom, 1_000);
            $this->fail('The calculator ran although the flag is off.');
        } catch (InvalidProduction $exception) {
            $this->assertSame('feature_disabled', $exception->reason);
        }
    }

    public function test_the_cost_estimator_refuses_callers_without_the_costs_permission(): void
    {
        $bom = Bom::query()->findOrFail($this->bom());
        $cashier = $this->addMember($this->tenantId, SystemRole::Cashier);
        $this->actingAs($cashier);

        $this->expectException(AuthorizationException::class);

        $this->app->make(CostEstimator::class)->estimate($bom, 2_000);
    }

    public function test_the_estimate_gives_no_by_product_credit_when_the_quantity_is_too_small_to_yield_one(): void
    {
        $bom = $this->bom(['outputs' => [['sku' => 'CRUST', 'quantity' => '1', 'cost_share_percent' => '20']]]);

        $this->actingAs($this->owner)->getJson(route('manufacturing.boms.cost', ['bom' => $bom, 'quantity' => '0.001']))->assertOk()->assertJsonPath('cost.by_product_credit', 0);
        $this->actingAs($this->owner)->getJson(route('manufacturing.boms.cost', ['bom' => $bom, 'quantity' => '2']))->assertOk()->assertJsonPath('cost.by_product_credit', 902);
    }

    public function test_the_cost_endpoint_answers_422_for_an_oversized_quantity(): void
    {
        $bom = $this->bom(['lines' => [['component_sku' => 'FLOUR', 'quantity' => '5000']]]);

        $this->actingAs($this->owner)->getJson(route('manufacturing.boms.cost', ['bom' => $bom, 'quantity' => '999999999']))->assertStatus(422)->assertJsonValidationErrors('quantity');
    }

    public function test_reversing_the_only_incomplete_completion_clears_the_order_incomplete_flag(): void
    {
        $this->activate($this->bom());
        $this->stock();
        DB::table('catalog_products')->where('sku', 'YEAST')->update(['purchase_price_net' => null]);
        $id = $this->releasedOrder();
        $completion = (int) $this->complete($id, ['good_quantity' => '4'])->assertCreated()->assertJsonPath('completion.costs.rule_version', 1)->json('completion.id');
        $this->assertSame(1, (int) DB::table('manufacturing_orders')->where('id', $id)->value('cost_incomplete'));

        $this->actingAs($this->owner)->postJson(route('manufacturing.orders.reverse', [$id, $completion]), ['operation_key' => 'rev-incomplete-1', 'reason' => 'x'])->assertCreated();

        $this->assertSame(0, (int) DB::table('manufacturing_orders')->where('id', $id)->value('cost_incomplete'));
        $this->assertSame(1, (int) DB::table('manufacturing_completions')->where('id', $completion)->value('cost_rule_version'));
    }

    public function test_a_rate_change_between_partial_completions_never_books_a_negative_cost(): void
    {
        $this->activate($this->bom());
        $this->stock();
        $id = $this->releasedOrder();
        $first = $this->complete($id, ['good_quantity' => '5'])->assertCreated();
        $this->actingAs($this->owner);
        $this->app->make(SettingsStore::class)->update(new ManufacturingSettingsData(ManufacturingMode::Simple, null, 0, 600, 200), null);

        $second = $this->complete($id, ['good_quantity' => '5'])->assertCreated();

        $this->assertSame(7_750, $first->json('completion.costs.labor'));
        $this->assertSame(7_750, $second->json('completion.costs.labor'));
        $this->assertGreaterThanOrEqual(0, (float) $second->json('completion.costs.unit_cost'));
    }

    public function test_an_order_without_a_rate_snapshot_never_books_a_negative_cost_after_a_rate_drop(): void
    {
        $this->activate($this->bom());
        $this->stock();
        $id = $this->releasedOrder();
        $this->complete($id, ['good_quantity' => '5'])->assertCreated();
        DB::table('manufacturing_orders')->where('id', $id)->update(['labor_rate_snapshot' => null, 'overhead_rate_snapshot' => null]);
        $this->actingAs($this->owner);
        $this->app->make(SettingsStore::class)->update(new ManufacturingSettingsData(ManufacturingMode::Simple, null, 0, 600, 200), null);

        $second = $this->complete($id, ['good_quantity' => '5'])->assertCreated();

        $this->assertSame(0, $second->json('completion.costs.labor'));
        $this->assertSame(0, $second->json('completion.costs.overhead'));
        $this->assertTrue($second->json('completion.costs.incomplete'));
        $this->assertGreaterThanOrEqual(0, (float) $second->json('completion.costs.unit_cost'));
    }

    public function test_the_backfill_fills_open_orders_without_completions_and_leaves_the_partly_completed_ones_null(): void
    {
        $this->activate($this->bom());
        $this->stock();
        $untouched = $this->releasedOrder();
        $partial = $this->releasedOrder();
        $this->complete($partial, ['good_quantity' => '5'])->assertCreated();
        DB::table('manufacturing_orders')->whereIn('id', [$untouched, $partial])->update(['labor_rate_snapshot' => null, 'overhead_rate_snapshot' => null]);

        $this->assertSame(1, RateSnapshotBackfill::run());

        $this->assertSame(6_000, (int) DB::table('manufacturing_orders')->where('id', $untouched)->value('labor_rate_snapshot'));
        $this->assertSame(2_000, (int) DB::table('manufacturing_orders')->where('id', $untouched)->value('overhead_rate_snapshot'));
        $this->assertNull(DB::table('manufacturing_orders')->where('id', $partial)->value('labor_rate_snapshot'));

        $this->complete($partial, ['good_quantity' => '5'])->assertCreated()->assertJsonPath('completion.costs.incomplete', true);
        $this->assertSame(1, (int) DB::table('manufacturing_orders')->where('id', $partial)->value('cost_incomplete'));
    }

    public function test_rate_changes_flag_toggles_reversals_and_retries_keep_the_rows_equal_to_the_order_totals(): void
    {
        DB::table('catalog_products')->where('sku', 'YEAST')->update(['purchase_price_net' => null]);
        $lines = [['component_sku' => 'FLOUR', 'quantity' => '1'], ['component_sku' => 'YEAST', 'quantity' => '0.01']];
        $this->activate($this->bom(['lines' => $lines]));
        $this->activate((int) $this->actingAs($this->owner)->postJson(route('manufacturing.boms.store'), $this->bomPayload('CRUST', ['output_quantity' => '1', 'valid_from' => '2026-01-01', 'lines' => $lines]))->assertCreated()->json('bom.id'));
        $this->activate((int) $this->actingAs($this->owner)->postJson(route('manufacturing.boms.store'), $this->bomPayload('BREAD', ['output_quantity' => '1', 'valid_from' => '2026-02-01', 'lines' => [['component_sku' => 'CRUST', 'quantity' => '1']]]))->assertCreated()->json('bom.id'));
        $this->stock();
        $crust = $this->orderFor('CRUST', '4');

        $first = $this->complete($crust, ['good_quantity' => '2', 'operation_key' => 'combined-key-0001'])->assertCreated();
        $this->complete($crust, ['good_quantity' => '2', 'operation_key' => 'combined-key-0001'])->assertOk();
        $this->app->make(SettingsStore::class)->update(new ManufacturingSettingsData(ManufacturingMode::Simple, null, 0, 600, 200), null);
        $this->actingAs($this->owner)->postJson(route('manufacturing.orders.reverse', [$crust, $first->json('completion.id')]), ['operation_key' => 'combined-rev-0001', 'reason' => 'Mistake'])->assertCreated();
        $this->disableFeature('manufacturing.costing');
        $this->complete($crust, ['good_quantity' => '1'])->assertCreated();
        $this->enableFeature('manufacturing.costing');
        $this->complete($crust, ['good_quantity' => '1'])->assertCreated()->assertJsonPath('completion.costs.incomplete', true);

        $sums = DB::table('manufacturing_completions')->where('order_id', $crust)->selectRaw('SUM(material_cost) AS material, SUM(labor_cost) AS labor, SUM(overhead_cost) AS overhead, SUM(by_product_credit) AS credit')->first();
        $order = DB::table('manufacturing_orders')->where('id', $crust)->first();
        $this->assertSame((int) $order->material_cost, (int) $sums->material);
        $this->assertSame((int) $order->labor_cost, (int) $sums->labor);
        $this->assertSame((int) $order->overhead_cost, (int) $sums->overhead);
        $this->assertSame((int) $order->by_product_credit, (int) $sums->credit);
        $this->assertSame(1, (int) $order->cost_incomplete);
        $this->assertSame(4, DB::table('manufacturing_completions')->where('order_id', $crust)->count());
        $this->assertGreaterThanOrEqual(0, (int) $order->labor_cost);

        $bread = $this->orderFor('BREAD', '2');
        $this->complete($bread, ['good_quantity' => '2'])->assertCreated()->assertJsonPath('completion.costs.incomplete', true);
    }

    public function test_enabling_costing_mid_order_costs_only_the_units_completed_with_costing_on(): void
    {
        $this->activate($this->bom());
        $this->stock();
        $id = $this->releasedOrder();
        $this->disableFeature('manufacturing.costing');
        $this->complete($id, ['good_quantity' => '5'])->assertCreated();
        $this->enableFeature('manufacturing.costing');

        $second = $this->complete($id, ['good_quantity' => '5'])->assertCreated();

        $second->assertJsonPath('completion.costs.labor', 7_750)->assertJsonPath('completion.costs.incomplete', true);
        $this->assertSame(7_750, (int) DB::table('manufacturing_orders')->where('id', $id)->value('labor_cost'));
        $this->assertSame(1, (int) DB::table('manufacturing_orders')->where('id', $id)->value('cost_incomplete'));
    }

    public function test_an_incomplete_semi_finished_cost_marks_the_parent_incomplete(): void
    {
        DB::table('catalog_products')->where('sku', 'YEAST')->update(['purchase_price_net' => null]);
        $this->activate($this->bom(['lines' => [['component_sku' => 'FLOUR', 'quantity' => '1'], ['component_sku' => 'YEAST', 'quantity' => '0.01']]]));
        $semi = (int) $this->actingAs($this->owner)->postJson(route('manufacturing.boms.store'), $this->bomPayload('CRUST', ['output_quantity' => '1', 'valid_from' => '2026-01-01', 'lines' => [['component_sku' => 'FLOUR', 'quantity' => '1'], ['component_sku' => 'YEAST', 'quantity' => '0.01']]]))->assertCreated()->json('bom.id');
        $this->activate($semi);
        $parent = (int) $this->actingAs($this->owner)->postJson(route('manufacturing.boms.store'), $this->bomPayload('BREAD', ['output_quantity' => '1', 'valid_from' => '2026-02-01', 'lines' => [['component_sku' => 'CRUST', 'quantity' => '1']]]))->assertCreated()->json('bom.id');
        $this->activate($parent);
        $this->stock();

        $crustOrder = (int) $this->actingAs($this->owner)->postJson(route('manufacturing.orders.store'), ['product_sku' => 'CRUST', 'location_id' => $this->locationId, 'planned_quantity' => '4'])->assertCreated()->json('order.id');
        $this->actingAs($this->owner)->postJson(route('manufacturing.orders.release', $crustOrder))->assertOk();
        $this->complete($crustOrder, ['good_quantity' => '4'])->assertCreated()->assertJsonPath('completion.costs.incomplete', true);

        $breadOrder = (int) $this->actingAs($this->owner)->postJson(route('manufacturing.orders.store'), ['product_sku' => 'BREAD', 'location_id' => $this->locationId, 'planned_quantity' => '2'])->assertCreated()->json('order.id');
        $this->actingAs($this->owner)->postJson(route('manufacturing.orders.release', $breadOrder))->assertOk();

        $this->complete($breadOrder, ['good_quantity' => '2'])->assertCreated()->assertJsonPath('completion.costs.incomplete', true);
    }

    public function test_a_zero_or_negative_produced_cost_is_not_used_as_a_component_source(): void
    {
        $this->activate($this->bom());
        $this->stock();
        $id = $this->releasedOrder();
        $this->complete($id, ['good_quantity' => '2'])->assertCreated();
        $source = $this->app->make(CatalogComponentCostSource::class);
        $product = (int) DB::table('catalog_products')->where('sku', 'BREAD')->value('id');

        $this->assertArrayHasKey($product, $source->unitCosts([$product]));

        foreach (['-3800.0000', '0.0000'] as $value) {
            DB::table('manufacturing_completions')->update(['unit_cost' => $value]);
            $this->assertSame([], $source->unitCosts([$product]));
        }
    }

    private function price(string $sku, int $minor): void
    {
        DB::table('catalog_products')->where('sku', $sku)->update(['purchase_price_net' => $minor, 'price_currency' => 'HUF']);
    }

    private function stock(): void
    {
        foreach (['FLOUR' => '10', 'YEAST' => '1'] as $sku => $quantity) {
            $this->app->make(StockLedger::class)->record(new StockMovementInput(locationId: $this->locationId, productId: (int) DB::table('catalog_products')->where('sku', $sku)->value('id'), quantity: $quantity, reason: StockMovementReason::Receipt));
        }
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return $this->bomPayload('BREAD', array_replace([
            'output_quantity' => '2',
            'valid_from' => '2026-01-01',
            'labor_minutes' => 30,
            'labor_cost_fixed' => 100,
            'overhead_cost_fixed' => 50,
            'lines' => [
                ['component_sku' => 'FLOUR', 'quantity' => '0,5', 'loss_percent' => '10'],
                ['component_sku' => 'YEAST', 'quantity' => '0.007'],
            ],
        ], $overrides));
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function bom(array $overrides = []): int
    {
        return (int) $this->actingAs($this->owner)->postJson(route('manufacturing.boms.store'), $this->payload($overrides))->assertCreated()->json('bom.id');
    }

    private function activate(int $id): void
    {
        $this->actingAs($this->owner)->postJson(route('manufacturing.boms.activate', $id))->assertOk();
    }

    private function orderFor(string $sku, string $quantity): int
    {
        $id = (int) $this->actingAs($this->owner)->postJson(route('manufacturing.orders.store'), ['product_sku' => $sku, 'location_id' => $this->locationId, 'planned_quantity' => $quantity])->assertCreated()->json('order.id');
        $this->actingAs($this->owner)->postJson(route('manufacturing.orders.release', $id))->assertOk();

        return $id;
    }

    private function releasedOrder(): int
    {
        $id = (int) $this->actingAs($this->owner)->postJson(route('manufacturing.orders.store'), ['product_sku' => 'BREAD', 'location_id' => $this->locationId, 'planned_quantity' => '10'])->assertCreated()->json('order.id');
        $this->actingAs($this->owner)->postJson(route('manufacturing.orders.release', $id))->assertOk();

        return $id;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return TestResponse<JsonResponse>
     */
    private function complete(int $orderId, array $payload): TestResponse
    {
        return $this->actingAs($this->owner)->postJson(route('manufacturing.orders.complete', $orderId), array_replace(['operation_key' => 'op-'.bin2hex(random_bytes(6))], $payload));
    }
}
