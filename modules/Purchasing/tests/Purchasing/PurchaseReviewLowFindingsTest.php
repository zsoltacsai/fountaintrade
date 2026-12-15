<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Tests\Purchasing;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Purchasing\Models\Order;
use FountainTrade\Purchasing\Models\OrderLine;
use FountainTrade\Purchasing\Models\Receipt;
use FountainTrade\Purchasing\Purchasing\LastPurchasePrices;
use FountainTrade\Purchasing\Tests\Concerns\InteractsWithPurchasingTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class PurchaseReviewLowFindingsTest extends TestCase
{
    use InteractsWithPurchasingTenants;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableFeature('purchasing.orders');
    }

    public function test_the_receipts_of_a_fractional_order_add_up_to_the_order_totals(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        $supplier = $this->createSupplier($tenantId);
        $this->createProduct($tenantId);
        $this->actAsTenant($tenantId);
        $orderId = (int) $this->actingAs($manager)
            ->postJson(route('purchasing.orders.store'), $this->orderPayload($supplier->id, $location, [
                'lines' => [['product_sku' => 'COF-500', 'quantity' => '1', 'unit_cost' => '1499', 'vat_rate_bp' => 2700]],
            ]))
            ->assertCreated()
            ->json('order.id');
        $this->actingAs($manager)->postJson(route('purchasing.orders.place', ['order' => $orderId]))->assertOk();
        $lineId = (int) OrderLine::withoutTenantScope()->where('order_id', $orderId)->value('id');

        foreach (['half-key-0001', 'half-key-0002'] as $key) {
            $this->actingAs($manager)
                ->postJson(route('purchasing.orders.receive', ['order' => $orderId]), ['idempotency_key' => $key, 'lines' => [['order_line_id' => $lineId, 'quantity' => '0.5']]])
                ->assertCreated();
        }

        $order = Order::withoutTenantScope()->findOrFail($orderId);
        $receipts = Receipt::withoutTenantScope()->where('order_id', $orderId);

        $this->assertSame($order->net_total, (int) (clone $receipts)->sum('net_total'));
        $this->assertSame($order->vat_total, (int) (clone $receipts)->sum('vat_total'));
        $this->assertSame($order->gross_total, (int) (clone $receipts)->sum('gross_total'));
        $this->assertSame($order->net_total, (int) DB::table('purchasing_receipt_lines')->where('order_line_id', $lineId)->sum('net_total'));
    }

    public function test_a_role_without_the_permission_gets_403_before_the_validation_runs(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $cashier = $this->addMember($tenantId, SystemRole::Cashier);
        $this->actAsTenant($tenantId);

        $this->actingAs($cashier)->postJson(route('purchasing.receipts.store'), [])->assertForbidden();
        $this->actingAs($cashier)->postJson(route('purchasing.suppliers.store'), [])->assertForbidden();
        $this->actingAs($cashier)->postJson(route('purchasing.orders.store'), [])->assertForbidden();
    }

    public function test_an_inactive_supplier_cannot_receive_a_new_standalone_receipt(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        $supplier = $this->createSupplier($tenantId, ['active' => false]);
        $this->createProduct($tenantId);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->postJson(route('purchasing.receipts.store'), $this->receiptPayload(['location_id' => $location, 'supplier_id' => $supplier->id]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('supplier_id');

        $this->assertSame(0, Receipt::withoutTenantScope()->count());
    }

    public function test_a_zero_cost_receipt_does_not_become_the_last_purchase_price(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        $productId = $this->createProduct($tenantId);
        $this->actAsTenant($tenantId);

        foreach ([['paid-key-0001', '1000'], ['free-key-0002', '0']] as [$key, $cost]) {
            $this->actingAs($manager)
                ->postJson(route('purchasing.receipts.store'), $this->receiptPayload([
                    'location_id' => $location,
                    'idempotency_key' => $key,
                    'lines' => [['product_sku' => 'COF-500', 'quantity' => '1', 'unit_cost' => $cost, 'vat_rate_bp' => 2700]],
                ]))
                ->assertCreated();
        }

        $this->assertSame(1000, $this->app->make(LastPurchasePrices::class)->forProducts([$productId])[$productId]->unitCostNet);
    }
}
