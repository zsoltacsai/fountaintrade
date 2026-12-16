<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Tests\Purchasing;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Purchasing\Models\Order;
use FountainTrade\Purchasing\Models\OrderLine;
use FountainTrade\Purchasing\Models\Supplier;
use FountainTrade\Purchasing\Purchasing\OrderStatus;
use FountainTrade\Purchasing\Tests\Concerns\InteractsWithPurchasingTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class PurchaseSupplierDeletionGuardTest extends TestCase
{
    use InteractsWithPurchasingTenants;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableFeature('purchasing.orders');
    }

    public function test_a_supplier_with_a_draft_or_placed_or_partially_received_order_cannot_be_deleted(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        $this->createProduct($tenantId);
        $this->actAsTenant($tenantId);

        foreach (['draft', 'ordered', 'partially_received'] as $status) {
            $supplier = $this->createSupplier($tenantId, ['name' => 'Supplier '.$status]);
            $orderId = (int) $this->actingAs($manager)->postJson(route('purchasing.orders.store'), $this->orderPayload($supplier->id, $location))->json('order.id');

            if ($status !== 'draft') {
                $this->actingAs($manager)->postJson(route('purchasing.orders.place', ['order' => $orderId]))->assertOk();
            }

            if ($status === 'partially_received') {
                $lineId = (int) OrderLine::withoutTenantScope()->where('order_id', $orderId)->value('id');
                $this->actingAs($manager)
                    ->postJson(route('purchasing.orders.receive', ['order' => $orderId]), ['idempotency_key' => 'guard-key-0001', 'lines' => [['order_line_id' => $lineId, 'quantity' => '1']]])
                    ->assertCreated();
            }

            $this->actingAs($manager)
                ->deleteJson(route('purchasing.suppliers.destroy', ['supplier' => $supplier->id]))
                ->assertStatus(409)
                ->assertJsonPath('reason', 'supplier_has_open_orders');

            $this->assertTrue(Supplier::withoutTenantScope()->whereKey($supplier->id)->exists());
            $this->assertSame($supplier->id, Order::withoutTenantScope()->findOrFail($orderId)->supplier_id);
        }
    }

    public function test_a_supplier_whose_orders_are_all_final_can_still_be_deleted(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        $this->createProduct($tenantId);
        $this->actAsTenant($tenantId);
        $supplier = $this->createSupplier($tenantId);
        $orderId = (int) $this->actingAs($manager)->postJson(route('purchasing.orders.store'), $this->orderPayload($supplier->id, $location))->json('order.id');
        $this->actingAs($manager)->postJson(route('purchasing.orders.cancel', ['order' => $orderId]))->assertOk();

        $this->assertSame(OrderStatus::Cancelled, Order::withoutTenantScope()->findOrFail($orderId)->status);

        $this->actingAs($manager)
            ->deleteJson(route('purchasing.suppliers.destroy', ['supplier' => $supplier->id]))
            ->assertOk()
            ->assertJsonPath('deleted', true);

        $this->assertFalse(Supplier::withoutTenantScope()->whereKey($supplier->id)->exists());
    }

    public function test_the_open_order_of_another_tenant_supplier_does_not_block_this_tenant(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $supplier = $this->createSupplier($tenantId);
        [$otherTenant, $otherManager] = $this->tenantWithMember(SystemRole::Manager);
        $otherLocation = $this->createLocation($otherTenant);
        $this->createProduct($otherTenant);
        $otherSupplier = $this->createSupplier($otherTenant);
        $this->actAsTenant($otherTenant);
        $this->actingAs($otherManager)->postJson(route('purchasing.orders.store'), $this->orderPayload($otherSupplier->id, $otherLocation))->assertCreated();

        $this->actAsTenant($tenantId);
        $this->actingAs($manager)->deleteJson(route('purchasing.suppliers.destroy', ['supplier' => $supplier->id]))->assertOk();
    }
}
