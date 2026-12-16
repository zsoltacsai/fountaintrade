<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Tests\Orders;

use App\Models\User;
use FountainTrade\Inventory\Contracts\StockLedger;
use FountainTrade\Inventory\Contracts\StockMovementInput;
use FountainTrade\Inventory\Contracts\StockMovementReason;
use FountainTrade\Manufacturing\Contracts\ProductionOrderStatus;
use FountainTrade\Manufacturing\Models\ProductionOrder;
use FountainTrade\Manufacturing\Models\ProductionOrderComponent;
use FountainTrade\Manufacturing\Orders\OrderReservations;
use FountainTrade\Manufacturing\Support\Quantity;
use FountainTrade\Manufacturing\Tests\Concerns\InteractsWithManufacturingTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

final class ReservationTest extends TestCase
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
        $id = (int) $this->actingAs($this->owner)->postJson(route('manufacturing.boms.store'), $this->bomPayload('BREAD', ['output_quantity' => '1', 'valid_from' => '2026-01-01', 'lines' => [['component_sku' => 'FLOUR', 'quantity' => '0.5']]]))->assertCreated()->json('bom.id');
        $this->actingAs($this->owner)->postJson(route('manufacturing.boms.activate', $id))->assertOk();
        $this->app->make(StockLedger::class)->record(new StockMovementInput(locationId: $this->locationId, productId: $this->flourId(), quantity: '100', reason: StockMovementReason::Receipt));
    }

    public function test_the_reservation_follows_the_order_lifecycle(): void
    {
        $first = $this->releasedOrder('10');
        $second = $this->releasedOrder('10');

        $this->assertSame('5.000', $this->reserved($first));
        $this->assertSame('5.000', $this->reserved($second));
        $this->assertSame([$this->flourId() => 10000], $this->app->make(OrderReservations::class)->reservedAt($this->locationId));
        $this->assertSame([$this->flourId() => 5000], $this->app->make(OrderReservations::class)->reservedAt($this->locationId, $first));
        $this->assertDrift();

        $completion = (int) $this->complete($first, '4')->assertCreated()->json('completion.id');
        $this->assertSame('3.000', $this->reserved($first));
        $this->assertDrift();

        $this->actingAs($this->owner)->postJson(route('manufacturing.orders.reverse', [$first, $completion]), ['operation_key' => 'key-rev-'.bin2hex(random_bytes(4)), 'reason' => 'Wrong batch'])->assertCreated();
        $this->assertSame('5.000', $this->reserved($first));
        $this->assertDrift();

        $this->actingAs($this->owner)->postJson(route('manufacturing.orders.cancel', $second), ['reason' => 'No demand'])->assertOk();
        $this->assertNull($this->reserved($second));

        $this->complete($first, '10')->assertCreated();
        $this->assertSame(ProductionOrderStatus::Closed, ProductionOrder::query()->findOrFail($first)->status);
        $this->assertNull($this->reserved($first));
        $this->assertSame(0, DB::table('manufacturing_order_reservations')->count());
        $this->assertDrift();
    }

    public function test_the_availability_of_another_order_counts_the_reservation_of_the_open_ones(): void
    {
        $this->releasedOrder('10');
        $third = $this->releasedOrder('10');

        $this->actingAs($this->owner)->getJson(route('manufacturing.orders.show', $third))->assertOk()
            ->assertJsonPath('order.components.0.reserved', '5.000')
            ->assertJsonPath('order.components.0.free', '95.000');
    }

    public function test_closing_an_order_early_releases_the_remaining_reservation(): void
    {
        $order = $this->releasedOrder('10');
        $this->complete($order, '4')->assertCreated();

        $this->actingAs($this->owner)->postJson(route('manufacturing.orders.close', $order), ['reason' => 'Enough'])->assertOk();

        $this->assertNull($this->reserved($order));
    }

    public function test_the_migration_backfill_shape_matches_the_maintained_rows(): void
    {
        $order = $this->releasedOrder('10');
        $this->complete($order, '4')->assertCreated();
        $maintained = DB::table('manufacturing_order_reservations')->orderBy('order_id')->orderBy('product_id')->get(['order_id', 'location_id', 'product_id', 'quantity'])->map(static fn (object $row): array => (array) $row)->all();

        $derived = DB::table('manufacturing_order_components as c')
            ->join('manufacturing_orders as o', static fn ($join) => $join->on('o.tenant_id', '=', 'c.tenant_id')->on('o.id', '=', 'c.order_id'))
            ->whereIn('o.status', ['released', 'in_progress', 'partially_completed'])
            ->whereColumn('c.required_quantity', '>', 'c.consumed_quantity')
            ->orderBy('c.order_id')->orderBy('c.component_product_id')
            ->selectRaw('c.order_id as order_id, o.location_id as location_id, c.component_product_id as product_id, c.required_quantity - c.consumed_quantity as quantity')
            ->get()->map(static fn (object $row): array => (array) $row)->all();

        $this->assertSame($derived, $maintained);
    }

    private function assertDrift(): void
    {
        $expected = [];

        foreach (ProductionOrder::query()->get() as $order) {
            if (! $order->status->isOpen()) {
                continue;
            }

            foreach (ProductionOrderComponent::query()->where('order_id', $order->id)->get() as $component) {
                $remaining = Quantity::toMillis($component->required_quantity) - Quantity::toMillis($component->consumed_quantity);

                if ($remaining > 0) {
                    $expected[$order->id.':'.$component->component_product_id] = Quantity::fromMillis($remaining);
                }
            }
        }

        $actual = DB::table('manufacturing_order_reservations')->get()->mapWithKeys(static fn (object $row): array => [$row->order_id.':'.$row->product_id => (string) $row->quantity])->all();

        ksort($expected);
        ksort($actual);
        $this->assertSame($expected, $actual);
    }

    private function reserved(int $orderId): ?string
    {
        $value = DB::table('manufacturing_order_reservations')->where('order_id', $orderId)->value('quantity');

        return $value === null ? null : (string) $value;
    }

    private function flourId(): int
    {
        return (int) DB::table('catalog_products')->where('sku', 'FLOUR')->value('id');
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
        return $this->actingAs($this->owner)->postJson(route('manufacturing.orders.complete', $orderId), ['operation_key' => 'op-'.bin2hex(random_bytes(6)), 'good_quantity' => $good]);
    }
}
