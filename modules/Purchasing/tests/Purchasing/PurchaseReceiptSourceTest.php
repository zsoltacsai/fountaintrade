<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Tests\Purchasing;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Purchasing\Models\OrderLine;
use FountainTrade\Purchasing\Models\Receipt;
use FountainTrade\Purchasing\Tests\Concerns\InteractsWithPurchasingTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class PurchaseReceiptSourceTest extends TestCase
{
    use InteractsWithPurchasingTenants;
    use RefreshDatabase;

    public function test_a_standalone_receipt_links_its_stock_movement_to_the_receipt(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        $this->createProduct($tenantId);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->postJson(route('purchasing.receipts.store'), $this->receiptPayload(['location_id' => $location]))
            ->assertCreated();

        $receipt = Receipt::withoutTenantScope()->firstOrFail();
        $movement = DB::table('inventory_stock_movements')->where('reason', 'receipt')->sole();

        $this->assertSame('purchasing.receipt', $movement->source_type);
        $this->assertSame($receipt->id, (int) $movement->source_id);
    }

    public function test_every_order_receipt_links_its_own_stock_movement_to_its_own_receipt(): void
    {
        $this->enableFeature('purchasing.orders');
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        $supplier = $this->createSupplier($tenantId);
        $this->createProduct($tenantId);
        $this->actAsTenant($tenantId);

        $orderId = (int) $this->actingAs($manager)
            ->postJson(route('purchasing.orders.store'), $this->orderPayload($supplier->id, $location))
            ->assertCreated()
            ->json('order.id');
        $this->actingAs($manager)->postJson(route('purchasing.orders.place', ['order' => $orderId]))->assertOk();
        $lineId = (int) OrderLine::withoutTenantScope()->where('order_id', $orderId)->value('id');

        foreach (['order-key-0001', 'order-key-0002'] as $key) {
            $this->actingAs($manager)
                ->postJson(route('purchasing.orders.receive', ['order' => $orderId]), [
                    'idempotency_key' => $key,
                    'lines' => [['order_line_id' => $lineId, 'quantity' => '1']],
                ])
                ->assertCreated();
        }

        $receiptIds = Receipt::withoutTenantScope()->where('order_id', $orderId)->orderBy('id')->pluck('id')->all();
        $sourceIds = DB::table('inventory_stock_movements')->where('source_type', 'purchasing.receipt')->orderBy('id')->pluck('source_id')->map(static fn (mixed $id): int => (int) $id)->all();

        $this->assertCount(2, $receiptIds);
        $this->assertSame($receiptIds, $sourceIds);
    }
}
