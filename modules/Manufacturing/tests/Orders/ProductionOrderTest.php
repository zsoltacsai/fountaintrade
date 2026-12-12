<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Tests\Orders;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantDataPurge;
use FountainTrade\Inventory\Contracts\StockLedger;
use FountainTrade\Inventory\Contracts\StockLotQuantity;
use FountainTrade\Inventory\Contracts\StockMovementInput;
use FountainTrade\Inventory\Contracts\StockMovementReason;
use FountainTrade\Manufacturing\Contracts\InvalidProduction;
use FountainTrade\Manufacturing\Contracts\ProductionOrderDirectory;
use FountainTrade\Manufacturing\Contracts\ProductionOrderStatus;
use FountainTrade\Manufacturing\Import\BomReferenceGuard;
use FountainTrade\Manufacturing\Models\BomLineSubstitute;
use FountainTrade\Manufacturing\Models\ProductionOrder;
use FountainTrade\Manufacturing\Models\ProductionOrderComponent;
use FountainTrade\Manufacturing\Orders\OrderAvailability;
use FountainTrade\Manufacturing\Orders\OrderInput;
use FountainTrade\Manufacturing\Orders\ProductionOrderWriter;
use FountainTrade\Manufacturing\Tests\Concerns\InteractsWithManufacturingTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

final class ProductionOrderTest extends TestCase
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
        [$this->tenantId, $this->owner] = $this->tenantWithMember();
        $this->actAsTenant($this->tenantId);
        $this->locationId = $this->createLocation($this->tenantId);
        $this->createProduct($this->tenantId, 'BREAD', 'finished_good');
        $this->createProduct($this->tenantId, 'FLOUR');
        $this->createProduct($this->tenantId, 'YEAST');
    }

    public function test_an_order_is_planned_numbered_and_audited(): void
    {
        $first = $this->createOrder()->assertCreated();
        $second = $this->createOrder(['planned_quantity' => '3,5', 'due_on' => '2026-12-24', 'note' => 'Xmas'])->assertCreated();

        $first->assertJsonPath('order.label', 'GY-000001')->assertJsonPath('order.status', 'planned')->assertJsonPath('order.planned_quantity', '10.000');
        $second->assertJsonPath('order.label', 'GY-000002')->assertJsonPath('order.planned_quantity', '3.500')->assertJsonPath('order.due_on', '2026-12-24');
        $this->assertSame(2, DB::table('core_audit_logs')->where('action', 'manufacturing.order.created')->count());
        $this->assertNull(DB::table('manufacturing_orders')->where('number', 1)->value('bom_id'));
    }

    public function test_invalid_orders_are_rejected_without_writing(): void
    {
        $this->createOrder(['product_sku' => 'GHOST'])->assertJsonValidationErrors('lines');
        $this->createOrder(['planned_quantity' => '0'])->assertJsonValidationErrors('quantity');
        $this->createOrder(['planned_quantity' => '1,2345'])->assertJsonValidationErrors('quantity');
        $this->createOrder(['location_id' => 999_999])->assertJsonValidationErrors('location_id');
        $this->createOrder(['due_on' => '2026-02-31'])->assertJsonValidationErrors('due_on');
        $inactive = $this->createLocation($this->tenantId, ['active' => false]);
        $this->createOrder(['location_id' => $inactive])->assertJsonValidationErrors('location_id');

        $this->assertSame(0, DB::table('manufacturing_orders')->count());
    }

    public function test_a_planned_order_can_be_changed_but_a_released_one_cannot(): void
    {
        $this->activeBom();
        $id = (int) $this->createOrder()->json('order.id');

        $this->actingAs($this->owner)->putJson(route('manufacturing.orders.update', $id), $this->orderPayload(['planned_quantity' => '4']))->assertOk()->assertJsonPath('order.planned_quantity', '4.000');
        $this->actingAs($this->owner)->postJson(route('manufacturing.orders.release', $id))->assertOk();
        $this->actingAs($this->owner)->putJson(route('manufacturing.orders.update', $id), $this->orderPayload())->assertJsonValidationErrors('bom');

        $this->assertSame('4.000', DB::table('manufacturing_orders')->where('id', $id)->value('planned_quantity'));
    }

    public function test_release_snapshots_the_bom_with_gross_quantities_and_is_idempotent(): void
    {
        $bom = $this->activeBom();
        $id = (int) $this->createOrder()->json('order.id');

        $response = $this->actingAs($this->owner)->postJson(route('manufacturing.orders.release', $id))->assertOk();
        $response->assertJsonPath('order.status', 'released')->assertJsonPath('order.bom_version', 1)
            ->assertJsonPath('order.components.0.required', '2.750')
            ->assertJsonPath('order.components.1.required', '0.035');
        $releasedAt = DB::table('manufacturing_orders')->where('id', $id)->value('released_at');

        $this->actingAs($this->owner)->postJson(route('manufacturing.orders.release', $id))->assertOk();

        $this->assertSame($releasedAt, DB::table('manufacturing_orders')->where('id', $id)->value('released_at'));
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'manufacturing.order.released')->count());
        $this->assertSame(2, DB::table('manufacturing_order_components')->where('order_id', $id)->count());
        $this->assertSame($bom, (int) DB::table('manufacturing_orders')->where('id', $id)->value('bom_id'));
    }

    public function test_substitutes_do_not_change_the_requirement_and_stay_reachable_through_the_snapshot_line(): void
    {
        $this->createProduct($this->tenantId, 'GRAIN');
        $id = (int) $this->actingAs($this->owner)->postJson(route('manufacturing.boms.store'), $this->bomPayload('BREAD', [
            'output_quantity' => '2',
            'valid_from' => '2026-01-01',
            'lines' => [['component_sku' => 'FLOUR', 'quantity' => '0,5', 'loss_percent' => '10', 'substitutes' => [['sku' => 'GRAIN', 'ratio' => '2']]]],
        ]))->assertCreated()->json('bom.id');
        $this->actingAs($this->owner)->postJson(route('manufacturing.boms.activate', $id))->assertOk();
        $orderId = (int) $this->createOrder()->json('order.id');

        $this->actingAs($this->owner)->postJson(route('manufacturing.orders.release', $orderId))->assertOk()->assertJsonPath('order.components.0.required', '2.750');

        $component = ProductionOrderComponent::query()->where('order_id', $orderId)->firstOrFail();
        $this->assertNotNull($component->bom_line_id);
        $this->assertSame(1, BomLineSubstitute::query()->where('bom_line_id', $component->bom_line_id)->count());
        $this->assertSame($component->component_product_id, (int) DB::table('catalog_products')->where('sku', 'FLOUR')->value('id'));
    }

    public function test_release_locks_the_order_row(): void
    {
        $this->activeBom();
        $id = (int) $this->createOrder()->json('order.id');
        $statements = [];
        DB::listen(static function ($query) use (&$statements): void {
            $statements[] = strtolower($query->sql);
        });

        $this->actingAs($this->owner)->postJson(route('manufacturing.orders.release', $id))->assertOk();

        $locks = array_filter($statements, static fn (string $sql): bool => str_contains($sql, 'manufacturing_orders') && str_contains($sql, 'for update'));
        $this->assertNotEmpty($locks);
    }

    public function test_a_later_bom_version_does_not_change_a_released_order(): void
    {
        $first = $this->activeBom();
        $id = (int) $this->createOrder()->json('order.id');
        $this->actingAs($this->owner)->postJson(route('manufacturing.orders.release', $id))->assertOk();

        $second = (int) $this->actingAs($this->owner)->postJson(route('manufacturing.boms.versions.store', $first))->json('bom.id');
        $this->actingAs($this->owner)->putJson(route('manufacturing.boms.update', $second), $this->bomPayload('BREAD', ['output_quantity' => '2', 'valid_from' => '2026-12-12', 'lines' => [['component_sku' => 'FLOUR', 'quantity' => '9']]]))->assertOk();
        $this->actingAs($this->owner)->postJson(route('manufacturing.boms.activate', $second))->assertOk();

        $this->assertSame('2.750', DB::table('manufacturing_order_components')->where('order_id', $id)->orderBy('line_no')->value('required_quantity'));
        $this->assertSame($first, (int) DB::table('manufacturing_orders')->where('id', $id)->value('bom_id'));
    }

    public function test_release_needs_an_active_bom_and_usable_products(): void
    {
        $id = (int) $this->createOrder()->json('order.id');
        $this->actingAs($this->owner)->postJson(route('manufacturing.orders.release', $id))->assertJsonValidationErrors('bom');

        $this->activeBom();
        DB::table('catalog_products')->where('sku', 'YEAST')->update(['deleted_at' => now()]);
        $this->actingAs($this->owner)->postJson(route('manufacturing.orders.release', $id))->assertJsonValidationErrors('lines');
        DB::table('catalog_products')->where('sku', 'YEAST')->update(['deleted_at' => null]);
        DB::table('inventory_locations')->where('id', $this->locationId)->update(['active' => false]);
        $this->actingAs($this->owner)->postJson(route('manufacturing.orders.release', $id))->assertJsonValidationErrors('location_id');

        $this->assertSame('planned', DB::table('manufacturing_orders')->where('id', $id)->value('status'));
        $this->assertSame(0, DB::table('manufacturing_order_components')->count());
    }

    public function test_cancel_needs_a_reason_and_is_idempotent(): void
    {
        $this->activeBom();
        $id = (int) $this->createOrder()->json('order.id');
        $this->actingAs($this->owner)->postJson(route('manufacturing.orders.release', $id))->assertOk();

        $this->actingAs($this->owner)->postJson(route('manufacturing.orders.cancel', $id), ['reason' => '  '])->assertJsonValidationErrors('reason');
        $this->actingAs($this->owner)->postJson(route('manufacturing.orders.cancel', $id), ['reason' => 'Customer cancelled'])->assertOk()->assertJsonPath('order.status', 'cancelled')->assertJsonPath('order.close_reason', 'Customer cancelled');
        $this->actingAs($this->owner)->postJson(route('manufacturing.orders.cancel', $id), ['reason' => 'Again'])->assertOk()->assertJsonPath('order.close_reason', 'Customer cancelled');

        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'manufacturing.order.cancelled')->count());
        $this->actingAs($this->owner)->postJson(route('manufacturing.orders.release', $id))->assertJsonValidationErrors('bom');
    }

    public function test_the_detail_shows_stock_reservations_and_shortages(): void
    {
        $this->activeBom();
        $this->receive('FLOUR', '4');
        $this->receive('YEAST', '1', [new StockLotQuantity('OLD', '2026-12-31', '1')]);
        DB::table('inventory_stock_lots')->where('lot_number', 'OLD')->update(['expires_on' => '2020-01-01']);
        $a = (int) $this->createOrder()->json('order.id');
        $b = (int) $this->createOrder()->json('order.id');
        $this->actingAs($this->owner)->postJson(route('manufacturing.orders.release', $a))->assertOk();
        $this->actingAs($this->owner)->postJson(route('manufacturing.orders.release', $b))->assertOk();

        $detail = $this->actingAs($this->owner)->getJson(route('manufacturing.orders.show', $b))->assertOk();

        $detail->assertJsonPath('order.components.0.on_hand', '4.000')
            ->assertJsonPath('order.components.0.reserved', '2.750')
            ->assertJsonPath('order.components.0.free', '1.250')
            ->assertJsonPath('order.components.0.shortage', '1.500')
            ->assertJsonPath('order.components.1.on_hand', '1.000')
            ->assertJsonPath('order.components.1.expired', '1.000')
            ->assertJsonPath('order.components.1.free', '0.000')
            ->assertJsonPath('order.components.1.shortage', '0.035');
    }

    public function test_permissions_flag_and_tenant_isolation(): void
    {
        $manager = $this->addMember($this->tenantId, SystemRole::Manager);
        $accountant = $this->addMember($this->tenantId, SystemRole::Accountant);
        $cashier = $this->addMember($this->tenantId, SystemRole::Cashier);
        $id = (int) $this->createOrder()->json('order.id');

        $this->actingAs($manager)->getJson(route('manufacturing.orders.show', $id))->assertOk();
        $this->actingAs($accountant)->getJson(route('manufacturing.orders.index'))->assertOk();
        $this->actingAs($accountant)->postJson(route('manufacturing.orders.store'), $this->orderPayload())->assertForbidden();
        $this->actingAs($accountant)->postJson(route('manufacturing.orders.release', $id))->assertForbidden();
        $this->actingAs($accountant)->postJson(route('manufacturing.orders.cancel', $id), ['reason' => 'x'])->assertForbidden();
        $this->actingAs($cashier)->getJson(route('manufacturing.orders.index'))->assertForbidden();

        [$otherId, $other] = $this->tenantWithMember();
        $this->actAsTenant($otherId);
        $this->actingAs($other)->getJson(route('manufacturing.orders.show', $id))->assertNotFound();
        $this->actingAs($other)->postJson(route('manufacturing.orders.cancel', $id), ['reason' => 'x'])->assertNotFound();
        $this->actingAs($other)->getJson(route('manufacturing.orders.index'))->assertOk()->assertJsonCount(0, 'orders');

        $this->app->make(ManagesTenantContext::class)->set((string) $this->tenantId);
        $this->disableFeature('manufacturing.orders');
        $this->actingAs($this->owner)->getJson(route('manufacturing.orders.index'))->assertNotFound();
    }

    public function test_the_directory_serves_open_orders_for_the_current_tenant_only(): void
    {
        $this->activeBom();
        $draft = (int) $this->createOrder()->json('order.id');
        $open = (int) $this->createOrder(['due_on' => '2026-12-20'])->json('order.id');
        $this->actingAs($this->owner)->postJson(route('manufacturing.orders.release', $open))->assertOk();
        [$otherId] = $this->tenantWithMember();
        DB::table('manufacturing_orders')->insert([
            'tenant_id' => $otherId, 'number' => 1, 'status' => 'released', 'product_id' => 1, 'location_id' => 1,
            'planned_quantity' => '1.000', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $directory = $this->app->make(ProductionOrderDirectory::class);

        $this->assertSame([$open], array_map(static fn ($order): int => $order->id, $directory->open()));
        $this->assertSame(ProductionOrderStatus::Planned, $directory->find($draft)?->status);
        $found = $directory->find($open);
        $this->assertNotNull($found);
        $this->assertCount(2, $found->components);
        $this->assertCount(1, $directory->between(now()->toImmutable()->setDate(2026, 12, 19), now()->toImmutable()->setDate(2026, 12, 21)));

        $this->app->make(ManagesTenantContext::class)->clear();
        $this->expectException(MissingTenantContext::class);
        $directory->open();
    }

    public function test_the_guard_and_the_purge_cover_the_orders(): void
    {
        $this->activeBom();
        $id = (int) $this->createOrder(['note' => 'Call Anna'])->json('order.id');
        $this->actingAs($this->owner)->postJson(route('manufacturing.orders.release', $id))->assertOk();
        $guard = $this->app->make(BomReferenceGuard::class);
        $bread = (int) DB::table('catalog_products')->where('sku', 'BREAD')->value('id');

        $this->assertTrue($guard->isReferenced('products', $bread));

        $this->app->make(TenantDataPurge::class)->purge($this->tenantId);

        $this->assertSame(0, DB::table('manufacturing_orders')->where('tenant_id', $this->tenantId)->count());
        $this->assertSame(0, DB::table('manufacturing_order_components')->where('tenant_id', $this->tenantId)->count());
        $this->assertSame(0, DB::table('manufacturing_order_sequences')->where('tenant_id', $this->tenantId)->count());
    }

    public function test_the_services_refuse_to_run_when_the_orders_flag_is_off(): void
    {
        $this->activeBom();
        $id = (int) $this->createOrder()->json('order.id');
        $order = ProductionOrder::query()->findOrFail($id);
        $writer = $this->app->make(ProductionOrderWriter::class);
        $directory = $this->app->make(ProductionOrderDirectory::class);

        $this->disableFeature('manufacturing.orders');

        $this->assertSame([], $this->app->make(OrderAvailability::class)->for($order));
        $this->assertNull($directory->find($id));
        $this->assertSame([], $directory->open());
        foreach ([
            static fn () => $writer->release($order, null),
            static fn () => $writer->cancel($order, 'x', null),
            static fn () => $writer->create(new OrderInput($order->product_id, $order->location_id, '1'), null),
        ] as $action) {
            try {
                $action();
                $this->fail('The service ran although the flag is off.');
            } catch (InvalidProduction $exception) {
                $this->assertSame('feature_disabled', $exception->reason);
            }
        }

        $this->assertSame('planned', DB::table('manufacturing_orders')->where('id', $id)->value('status'));
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function orderPayload(array $overrides = []): array
    {
        return array_replace([
            'product_sku' => 'BREAD',
            'location_id' => $this->locationId,
            'planned_quantity' => '10',
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return TestResponse<JsonResponse>
     */
    private function createOrder(array $overrides = []): TestResponse
    {
        return $this->actingAs($this->owner)->postJson(route('manufacturing.orders.store'), $this->orderPayload($overrides));
    }

    private function activeBom(): int
    {
        $id = (int) $this->actingAs($this->owner)->postJson(route('manufacturing.boms.store'), $this->bomPayload('BREAD', [
            'output_quantity' => '2',
            'valid_from' => '2026-01-01',
            'lines' => [
                ['component_sku' => 'FLOUR', 'quantity' => '0,5', 'loss_percent' => '10'],
                ['component_sku' => 'YEAST', 'quantity' => '0.007'],
            ],
        ]))->assertCreated()->json('bom.id');
        $this->actingAs($this->owner)->postJson(route('manufacturing.boms.activate', $id))->assertOk();

        return $id;
    }

    /**
     * @param  list<StockLotQuantity>  $lots
     */
    private function receive(string $sku, string $quantity, array $lots = []): void
    {
        $this->app->make(StockLedger::class)->record(new StockMovementInput(
            locationId: $this->locationId,
            productId: (int) DB::table('catalog_products')->where('sku', $sku)->value('id'),
            quantity: $quantity,
            reason: StockMovementReason::Receipt,
            lots: $lots,
        ));
    }
}
