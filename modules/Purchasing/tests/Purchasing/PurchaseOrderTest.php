<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Tests\Purchasing;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Purchasing\Events\PurchaseOrderChanged;
use FountainTrade\Purchasing\Models\Order;
use FountainTrade\Purchasing\Models\OrderLine;
use FountainTrade\Purchasing\Purchasing\OrderStatus;
use FountainTrade\Purchasing\Purchasing\PurchaseOrders;
use FountainTrade\Purchasing\Tests\Concerns\InteractsWithPurchasingTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class PurchaseOrderTest extends TestCase
{
    use InteractsWithPurchasingTenants;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableFeature('purchasing.orders');
    }

    public function test_a_draft_order_stores_the_totals_the_supplier_snapshot_and_a_number_without_touching_the_stock(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        $supplier = $this->createSupplier($tenantId, ['name' => 'Bean Supplier']);
        $this->createProduct($tenantId);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->postJson(route('purchasing.orders.store'), $this->orderPayload($supplier->id, $location))
            ->assertCreated()
            ->assertJsonPath('order.number', 1)
            ->assertJsonPath('order.status', 'draft')
            ->assertJsonPath('order.supplier_name', 'Bean Supplier')
            ->assertJsonPath('order.expected_on', '2026-12-20')
            ->assertJsonPath('order.net_total', 4000)
            ->assertJsonPath('order.vat_total', 1080)
            ->assertJsonPath('order.gross_total', 5080)
            ->assertJsonPath('order.editable', true)
            ->assertJsonPath('order.can_place', true)
            ->assertJsonPath('order.lines.0.product_sku', 'COF-500')
            ->assertJsonPath('order.lines.0.unit_cost', '1000');

        $this->actingAs($manager)
            ->postJson(route('purchasing.orders.store'), $this->orderPayload($supplier->id, $location))
            ->assertCreated()
            ->assertJsonPath('order.number', 2);

        $this->assertSame(2, Order::withoutTenantScope()->count());
        $this->assertSame(0, DB::table('inventory_stock_movements')->count());
        $this->assertDatabaseHas('core_audit_logs', [
            'action' => 'purchasing.order.created',
            'tenant_id' => $tenantId,
            'subject_type' => 'purchasing_order',
        ]);
    }

    public function test_the_order_routes_are_hidden_while_the_feature_flag_is_off(): void
    {
        $this->disableFeature('purchasing.orders');
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)->getJson(route('purchasing.orders.index'))->assertNotFound();
        $this->actingAs($manager)->postJson(route('purchasing.orders.store'), [])->assertNotFound();
        $this->actingAs($manager)->postJson(route('purchasing.orders.place', ['order' => 1]))->assertNotFound();
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>, string}>
     */
    public static function invalidOrders(): iterable
    {
        yield 'empty lines' => ['lines', ['lines' => []], 'lines'];
        yield 'unknown sku' => ['lines', ['lines' => [['product_sku' => 'NOPE', 'quantity' => '1', 'unit_cost' => '10', 'vat_rate_bp' => 2700]]], 'lines'];
        yield 'zero quantity' => ['lines', ['lines' => [['product_sku' => 'COF-500', 'quantity' => '0', 'unit_cost' => '10', 'vat_rate_bp' => 2700]]], 'lines.0.quantity'];
        yield 'bad date' => ['date', ['expected_on' => '20/12/2026'], 'expected_on'];
        yield 'missing supplier' => ['supplier', ['supplier_id' => null], 'supplier_id'];
        yield 'unknown supplier' => ['supplier', ['supplier_id' => 999999], 'supplier_id'];
        yield 'unknown location' => ['location', ['location_id' => 999999], 'location_id'];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('invalidOrders')]
    public function test_an_invalid_order_is_rejected_and_nothing_is_stored(string $case, array $overrides, string $errorKey): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        $supplier = $this->createSupplier($tenantId);
        $this->createProduct($tenantId);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->postJson(route('purchasing.orders.store'), $this->orderPayload($supplier->id, $location, $overrides))
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$errorKey]);

        $this->assertSame(0, Order::withoutTenantScope()->count());
        $this->assertSame(0, OrderLine::withoutTenantScope()->count());
    }

    public function test_an_inactive_supplier_location_or_product_is_rejected(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        $inactiveLocation = $this->createLocation($tenantId, ['active' => false]);
        $supplier = $this->createSupplier($tenantId);
        $inactiveSupplier = $this->createSupplier($tenantId, ['name' => 'Dormant', 'active' => false]);
        $this->createProduct($tenantId);
        $this->createProduct($tenantId, 'OLD-1', 'Old product');
        DB::table('catalog_products')->where('sku', 'OLD-1')->update(['active' => false]);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->postJson(route('purchasing.orders.store'), $this->orderPayload($inactiveSupplier->id, $location))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['supplier_id']);
        $this->actingAs($manager)
            ->postJson(route('purchasing.orders.store'), $this->orderPayload($supplier->id, $inactiveLocation))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['location_id']);
        $this->actingAs($manager)
            ->postJson(route('purchasing.orders.store'), $this->orderPayload($supplier->id, $location, [
                'lines' => [['product_sku' => 'OLD-1', 'quantity' => '1', 'unit_cost' => '10', 'vat_rate_bp' => 2700]],
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['lines']);

        $this->assertSame(0, Order::withoutTenantScope()->count());
    }

    public function test_a_draft_can_be_replaced_but_a_placed_order_cannot(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        $supplier = $this->createSupplier($tenantId, ['name' => 'First']);
        $other = $this->createSupplier($tenantId, ['name' => 'Second']);
        $this->createProduct($tenantId);
        $this->createProduct($tenantId, 'TEA-100', 'Tea');
        $this->actAsTenant($tenantId);

        $orderId = (int) $this->actingAs($manager)
            ->postJson(route('purchasing.orders.store'), $this->orderPayload($supplier->id, $location))
            ->json('order.id');

        $this->actingAs($manager)
            ->putJson(route('purchasing.orders.update', ['order' => $orderId]), $this->orderPayload($other->id, $location, [
                'lines' => [
                    ['product_sku' => 'TEA-100', 'quantity' => '2', 'unit_cost' => '500', 'vat_rate_bp' => 500],
                    ['product_sku' => 'COF-500', 'quantity' => '1', 'unit_cost' => '1000', 'vat_rate_bp' => 2700],
                ],
            ]))
            ->assertOk()
            ->assertJsonPath('order.supplier_name', 'Second')
            ->assertJsonPath('order.net_total', 2000)
            ->assertJsonCount(2, 'order.lines');

        $this->assertSame(2, OrderLine::withoutTenantScope()->where('order_id', $orderId)->count());
        $this->assertDatabaseHas('core_audit_logs', ['action' => 'purchasing.order.updated', 'subject_id' => $orderId]);

        $this->actingAs($manager)->postJson(route('purchasing.orders.place', ['order' => $orderId]))->assertOk();

        $this->actingAs($manager)
            ->putJson(route('purchasing.orders.update', ['order' => $orderId]), $this->orderPayload($supplier->id, $location))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['order']);

        $this->assertSame(2, OrderLine::withoutTenantScope()->where('order_id', $orderId)->count());
        $this->assertSame('Second', Order::withoutTenantScope()->findOrFail($orderId)->supplier_name);
    }

    public function test_placing_is_idempotent_and_announces_the_order_once(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        $supplier = $this->createSupplier($tenantId);
        $this->createProduct($tenantId);
        $this->actAsTenant($tenantId);

        $orderId = (int) $this->actingAs($manager)
            ->postJson(route('purchasing.orders.store'), $this->orderPayload($supplier->id, $location))
            ->json('order.id');

        $this->actingAs($manager)
            ->postJson(route('purchasing.orders.place', ['order' => $orderId]))
            ->assertOk()
            ->assertJsonPath('order.status', 'ordered')
            ->assertJsonPath('order.editable', false)
            ->assertJsonPath('order.can_cancel', true);
        $placedAt = Order::withoutTenantScope()->findOrFail($orderId)->placed_at;

        $this->actingAs($manager)
            ->postJson(route('purchasing.orders.place', ['order' => $orderId]))
            ->assertOk()
            ->assertJsonPath('order.status', 'ordered');

        $this->assertEquals($placedAt, Order::withoutTenantScope()->findOrFail($orderId)->placed_at);
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'purchasing.order.placed')->count());
        $this->assertSame(0, DB::table('inventory_stock_movements')->count());
    }

    public function test_placing_dispatches_the_change_event_with_the_previous_status(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        $supplier = $this->createSupplier($tenantId);
        $this->createProduct($tenantId);
        $this->actAsTenant($tenantId);
        $orderId = (int) $this->actingAs($manager)
            ->postJson(route('purchasing.orders.store'), $this->orderPayload($supplier->id, $location))
            ->json('order.id');

        Event::fake([PurchaseOrderChanged::class]);

        $this->actingAs($manager)->postJson(route('purchasing.orders.place', ['order' => $orderId]))->assertOk();

        Event::assertDispatchedTimes(PurchaseOrderChanged::class, 1);
        Event::assertDispatched(
            PurchaseOrderChanged::class,
            static fn (PurchaseOrderChanged $event): bool => $event->action === 'placed'
                && $event->orderId === $orderId
                && $event->previousStatus === 'draft'
                && $event->status === 'ordered'
                && $event->grossTotal === 5080,
        );
    }

    public function test_placing_fails_when_the_supplier_or_a_product_went_inactive_since_the_draft(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        $supplier = $this->createSupplier($tenantId);
        $this->createProduct($tenantId);
        $this->actAsTenant($tenantId);
        $orderId = (int) $this->actingAs($manager)
            ->postJson(route('purchasing.orders.store'), $this->orderPayload($supplier->id, $location))
            ->json('order.id');

        DB::table('catalog_products')->where('sku', 'COF-500')->update(['active' => false]);

        $this->actingAs($manager)
            ->postJson(route('purchasing.orders.place', ['order' => $orderId]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['lines']);

        DB::table('catalog_products')->where('sku', 'COF-500')->update(['active' => true]);
        DB::table('purchasing_suppliers')->where('id', $supplier->id)->update(['active' => false]);

        $this->actingAs($manager)
            ->postJson(route('purchasing.orders.place', ['order' => $orderId]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['supplier_id']);

        $this->assertSame(OrderStatus::Draft, Order::withoutTenantScope()->findOrFail($orderId)->status);
        $this->assertSame(0, DB::table('core_audit_logs')->where('action', 'purchasing.order.placed')->count());
    }

    public function test_cancelling_works_from_draft_and_ordered_is_idempotent_and_blocked_after_receipt(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        $supplier = $this->createSupplier($tenantId);
        $this->createProduct($tenantId);
        $this->actAsTenant($tenantId);

        $create = fn (): int => (int) $this->actingAs($manager)
            ->postJson(route('purchasing.orders.store'), $this->orderPayload($supplier->id, $location))
            ->json('order.id');

        $draft = $create();
        $this->actingAs($manager)->postJson(route('purchasing.orders.cancel', ['order' => $draft]))
            ->assertOk()->assertJsonPath('order.status', 'cancelled');
        $this->actingAs($manager)->postJson(route('purchasing.orders.cancel', ['order' => $draft]))
            ->assertOk()->assertJsonPath('order.status', 'cancelled');
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'purchasing.order.cancelled')->count());

        $this->actingAs($manager)->postJson(route('purchasing.orders.place', ['order' => $draft]))
            ->assertUnprocessable()->assertJsonValidationErrors(['order']);

        $ordered = $create();
        $this->actingAs($manager)->postJson(route('purchasing.orders.place', ['order' => $ordered]))->assertOk();
        $this->actingAs($manager)->postJson(route('purchasing.orders.cancel', ['order' => $ordered]))
            ->assertOk()->assertJsonPath('order.cancelled_at', fn (?string $value): bool => $value !== null);

        foreach ([OrderStatus::PartiallyReceived, OrderStatus::Received] as $status) {
            $received = $create();
            $this->actingAs($manager)->postJson(route('purchasing.orders.place', ['order' => $received]))->assertOk();
            DB::table('purchasing_orders')->where('id', $received)->update(['status' => $status->value]);

            $this->actingAs($manager)->postJson(route('purchasing.orders.cancel', ['order' => $received]))
                ->assertUnprocessable()->assertJsonValidationErrors(['order']);
            $this->assertSame($status, Order::withoutTenantScope()->findOrFail($received)->status);
        }
    }

    public function test_the_list_filters_by_status_paginates_and_uses_a_constant_number_of_queries(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        $supplier = $this->createSupplier($tenantId);
        $this->createProduct($tenantId);
        $this->actAsTenant($tenantId);

        $this->createOrders($manager, $supplier->id, $location, 3);
        $queriesFor = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson(route('purchasing.orders.index'))->assertOk();
            $count = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $count;
        };
        $this->actingAs($manager)->getJson(route('purchasing.orders.index'))->assertOk();
        $few = $queriesFor();

        $this->createOrders($manager, $supplier->id, $location, 24);
        $many = $queriesFor();

        $this->assertSame($few, $many);

        $this->actingAs($manager)
            ->getJson(route('purchasing.orders.index'))
            ->assertOk()
            ->assertJsonCount(25, 'orders')
            ->assertJsonPath('pagination.total', 27)
            ->assertJsonPath('pagination.last_page', 2)
            ->assertJsonPath('orders.0.number', 27);

        $this->actingAs($manager)
            ->getJson(route('purchasing.orders.index', ['page' => 2]))
            ->assertOk()
            ->assertJsonCount(2, 'orders');

        $this->actingAs($manager)
            ->getJson(route('purchasing.orders.index', ['status' => 'ordered']))
            ->assertOk()
            ->assertJsonCount(0, 'orders');

        $this->actingAs($manager)
            ->getJson(route('purchasing.orders.index', ['status' => 'bogus']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);
    }

    public function test_the_index_renders_the_inertia_page_for_a_manager(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->get(route('purchasing.orders.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('purchasing/Orders')
                ->where('canManage', true)
                ->has('orders', 0));
    }

    /**
     * @return iterable<string, array{SystemRole, bool}>
     */
    public static function roles(): iterable
    {
        yield 'owner' => [SystemRole::Owner, true];
        yield 'manager' => [SystemRole::Manager, true];
        yield 'cashier' => [SystemRole::Cashier, false];
        yield 'accountant' => [SystemRole::Accountant, false];
    }

    #[DataProvider('roles')]
    public function test_the_order_endpoints_follow_the_purchasing_permissions(SystemRole $role, bool $allowed): void
    {
        [$tenantId, $user] = $this->tenantWithMember($role);
        $location = $this->createLocation($tenantId);
        $supplier = $this->createSupplier($tenantId);
        $this->createProduct($tenantId);
        $this->actAsTenant($tenantId);

        $list = $this->actingAs($user)->getJson(route('purchasing.orders.index'));
        $store = $this->actingAs($user)->postJson(route('purchasing.orders.store'), $this->orderPayload($supplier->id, $location));

        if ($allowed) {
            $list->assertOk();
            $store->assertCreated();
        } else {
            $list->assertForbidden();
            $store->assertForbidden();
            $this->assertSame(0, Order::withoutTenantScope()->count());
        }
    }

    #[DataProvider('roles')]
    public function test_the_order_change_endpoints_follow_the_purchasing_manage_permission(SystemRole $role, bool $allowed): void
    {
        [$tenantId, $user] = $this->tenantWithMember($role);
        $location = $this->createLocation($tenantId);
        $supplier = $this->createSupplier($tenantId);
        $this->createProduct($tenantId);
        $this->actAsTenant($tenantId);
        $order = fn (): int => $this->app->make(PurchaseOrders::class)->create(
            $supplier->id,
            $location,
            null,
            null,
            null,
            $this->orderPayload($supplier->id, $location)['lines'],
        )->id;
        $ids = ['update' => $order(), 'place' => $order(), 'cancel' => $order()];

        $responses = [
            $this->actingAs($user)->putJson(route('purchasing.orders.update', ['order' => $ids['update']]), $this->orderPayload($supplier->id, $location, ['note' => 'Changed'])),
            $this->actingAs($user)->postJson(route('purchasing.orders.place', ['order' => $ids['place']])),
            $this->actingAs($user)->postJson(route('purchasing.orders.cancel', ['order' => $ids['cancel']])),
        ];

        foreach ($responses as $response) {
            $allowed ? $response->assertOk() : $response->assertForbidden();
        }

        if (! $allowed) {
            foreach ($ids as $id) {
                $this->assertSame(OrderStatus::Draft, Order::withoutTenantScope()->findOrFail($id)->status);
            }

            $this->assertNull(Order::withoutTenantScope()->findOrFail($ids['update'])->note);
            $this->assertSame(0, DB::table('core_audit_logs')->whereIn('action', ['purchasing.order.updated', 'purchasing.order.placed', 'purchasing.order.cancelled'])->count());
        }
    }

    public function test_orders_and_numbers_are_isolated_between_tenants(): void
    {
        [$tenantA, $managerA] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB, $managerB] = $this->tenantWithMember(SystemRole::Manager);
        $locationA = $this->createLocation($tenantA);
        $locationB = $this->createLocation($tenantB);
        $supplierA = $this->createSupplier($tenantA, ['name' => 'A supplier']);
        $supplierB = $this->createSupplier($tenantB, ['name' => 'B supplier']);
        $this->createProduct($tenantA);
        $this->createProduct($tenantB);

        $this->actAsTenant($tenantB);
        $foreignId = (int) $this->actingAs($managerB)
            ->postJson(route('purchasing.orders.store'), $this->orderPayload($supplierB->id, $locationB))
            ->assertCreated()
            ->assertJsonPath('order.number', 1)
            ->json('order.id');

        $this->actAsTenant($tenantA);
        $this->actingAs($managerA)
            ->postJson(route('purchasing.orders.store'), $this->orderPayload($supplierA->id, $locationA))
            ->assertCreated()
            ->assertJsonPath('order.number', 1);

        $this->actingAs($managerA)->getJson(route('purchasing.orders.index'))
            ->assertOk()->assertJsonCount(1, 'orders')->assertJsonPath('orders.0.supplier_name', 'A supplier');

        $this->actingAs($managerA)
            ->putJson(route('purchasing.orders.update', ['order' => $foreignId]), $this->orderPayload($supplierA->id, $locationA))
            ->assertNotFound();
        $this->actingAs($managerA)->postJson(route('purchasing.orders.place', ['order' => $foreignId]))->assertNotFound();
        $this->actingAs($managerA)->postJson(route('purchasing.orders.cancel', ['order' => $foreignId]))->assertNotFound();

        $this->actingAs($managerA)
            ->postJson(route('purchasing.orders.store'), $this->orderPayload($supplierB->id, $locationA))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['supplier_id']);
        $this->actingAs($managerA)
            ->postJson(route('purchasing.orders.store'), $this->orderPayload($supplierA->id, $locationB))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['location_id']);

        $foreign = Order::withoutTenantScope()->findOrFail($foreignId);
        $this->assertSame(OrderStatus::Draft, $foreign->status);
        $this->assertSame($tenantB, $foreign->tenant_id);
        $this->assertSame(1, OrderLine::query()->count());
        $this->assertSame(2, OrderLine::withoutTenantScope()->count());
    }

    private function createOrders(User $manager, int $supplierId, int $locationId, int $count): void
    {
        for ($i = 0; $i < $count; $i++) {
            $this->actingAs($manager)
                ->postJson(route('purchasing.orders.store'), $this->orderPayload($supplierId, $locationId))
                ->assertCreated();
        }
    }
}
