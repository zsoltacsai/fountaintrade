<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Tests\Orders;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Inventory\Contracts\InvalidStockMovement;
use FountainTrade\Inventory\Contracts\StockLedger;
use FountainTrade\Inventory\Contracts\StockMovementInput;
use FountainTrade\Inventory\Contracts\StockMovementReason;
use FountainTrade\Manufacturing\Tests\Concerns\InteractsWithManufacturingTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

final class NegativeStockTest extends TestCase
{
    use InteractsWithManufacturingTenants;
    use RefreshDatabase;

    private int $tenantId;

    private User $owner;

    private int $locationId;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['manufacturing.boms', 'manufacturing.orders'] as $flag) {
            $this->enableFeature($flag);
        }

        [$this->tenantId, $this->owner] = $this->tenantWithMember();
        $this->actAsTenant($this->tenantId);
        $this->locationId = $this->createLocation($this->tenantId);
        $this->createProduct($this->tenantId, 'BREAD', 'finished_good');
        $this->createProduct($this->tenantId, 'FLOUR', 'raw_material');
        $bom = (int) $this->actingAs($this->owner)->postJson(route('manufacturing.boms.store'), $this->bomPayload('BREAD', ['lines' => [['component_sku' => 'FLOUR', 'quantity' => '1']]]))->assertCreated()->json('bom.id');
        $this->actingAs($this->owner)->postJson(route('manufacturing.boms.activate', $bom))->assertOk();
    }

    public function test_the_setting_is_off_by_default_and_a_completion_with_missing_components_is_refused(): void
    {
        $this->actingAs($this->owner)->getJson(route('manufacturing.settings.edit'))->assertOk()->assertJsonPath('settings.allow_negative_stock', false);
        $this->receive('FLOUR', '2');
        $order = $this->releasedOrder('10');

        $this->complete($order, '5')->assertJsonValidationErrors('components');

        $this->assertSame('2.000', $this->level('FLOUR'));
        $this->assertSame(0, DB::table('manufacturing_completions')->count());
    }

    public function test_with_the_setting_on_the_completion_books_the_component_stock_negative_and_flags_it(): void
    {
        $this->allowNegative(true);
        $this->receive('FLOUR', '2');
        $order = $this->releasedOrder('10');

        $this->complete($order, '5')->assertCreated();

        $this->assertSame('-3.000', $this->level('FLOUR'));
        $this->assertSame('5.000', $this->level('BREAD'));
        $this->assertSame(1, DB::table('inventory_stock_movements')->where('reason', 'production_consumption')->where('resulted_negative', true)->count());
        $this->assertSame(0, DB::table('inventory_stock_movements')->where('reason', 'production_output')->where('resulted_negative', true)->count());
    }

    public function test_the_output_is_never_booked_negative_and_a_reversal_follows_the_setting(): void
    {
        $this->allowNegative(true);
        $this->receive('FLOUR', '2');
        $order = $this->releasedOrder('10');
        $completion = (int) $this->complete($order, '5')->assertCreated()->json('completion.id');
        $this->actingAs($this->owner)->postJson(route('manufacturing.orders.reverse', [$order, $completion]), ['operation_key' => 'neg-rev-00001', 'reason' => 'Wrong batch'])->assertCreated();

        $this->assertSame('2.000', $this->level('FLOUR'));
        $this->assertSame('0.000', $this->level('BREAD'));

        $this->allowNegative(false);
        $second = (int) $this->complete($order, '1')->assertCreated()->json('completion.id');
        DB::table('inventory_stock_levels')->where('product_id', DB::table('catalog_products')->where('sku', 'BREAD')->value('id'))->update(['quantity' => 0]);

        $this->actingAs($this->owner)->postJson(route('manufacturing.orders.reverse', [$order, $second]), ['operation_key' => 'neg-rev-00002', 'reason' => 'Sold already'])->assertJsonValidationErrors('components');
    }

    public function test_the_ledger_enforces_the_tenant_setting_even_when_a_caller_sets_the_flag(): void
    {
        $this->receive('FLOUR', '2');
        $productId = (int) DB::table('catalog_products')->where('sku', 'FLOUR')->value('id');
        $request = new StockMovementInput(locationId: $this->locationId, productId: $productId, quantity: '-5', reason: StockMovementReason::ProductionConsumption, allowNegativeProduction: true);

        try {
            $this->app->make(StockLedger::class)->record($request);
            $this->fail('The ledger accepted the flag while the setting was off.');
        } catch (InvalidStockMovement) {
            $this->assertSame('2.000', $this->level('FLOUR'));
        }

        $this->allowNegative(true);
        $this->app->make(StockLedger::class)->record($request);

        $this->assertSame('-3.000', $this->level('FLOUR'));
    }

    public function test_only_a_member_who_may_manage_the_settings_can_turn_the_setting_on(): void
    {
        $manager = $this->addMember($this->tenantId, SystemRole::Manager);

        $this->actingAs($manager)->putJson(route('manufacturing.settings.update'), ['mode' => 'simple', 'over_completion_basis_points' => 0, 'allow_negative_stock' => true])->assertForbidden();
        $this->assertSame(0, DB::table('manufacturing_settings')->where('allow_negative_stock', true)->count());
    }

    public function test_changing_the_setting_is_audited(): void
    {
        $this->allowNegative(true);

        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'manufacturing.settings.updated')->where('tenant_id', $this->tenantId)->count());
    }

    private function allowNegative(bool $allow): void
    {
        $this->actingAs($this->owner)->putJson(route('manufacturing.settings.update'), ['mode' => 'simple', 'over_completion_basis_points' => 0, 'allow_negative_stock' => $allow])->assertOk()->assertJsonPath('settings.allow_negative_stock', $allow);
    }

    private function level(string $sku): ?string
    {
        $value = DB::table('inventory_stock_levels')
            ->where('product_id', DB::table('catalog_products')->where('sku', $sku)->value('id'))
            ->where('location_id', $this->locationId)
            ->value('quantity');

        return $value === null ? null : (string) $value;
    }

    private function receive(string $sku, string $quantity): void
    {
        $this->app->make(StockLedger::class)->record(new StockMovementInput(locationId: $this->locationId, productId: (int) DB::table('catalog_products')->where('sku', $sku)->value('id'), quantity: $quantity, reason: StockMovementReason::Receipt));
    }

    private function releasedOrder(string $quantity): int
    {
        $id = (int) $this->actingAs($this->owner)->postJson(route('manufacturing.orders.store'), ['product_sku' => 'BREAD', 'location_id' => $this->locationId, 'planned_quantity' => $quantity])->assertCreated()->json('order.id');
        $this->actingAs($this->owner)->postJson(route('manufacturing.orders.release', $id))->assertOk();

        return $id;
    }

    /**
     * @return TestResponse<JsonResponse>
     */
    private function complete(int $orderId, string $good): TestResponse
    {
        return $this->actingAs($this->owner)->postJson(route('manufacturing.orders.complete', $orderId), ['operation_key' => 'neg-'.bin2hex(random_bytes(6)), 'good_quantity' => $good]);
    }
}
