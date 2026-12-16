<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Tests\Purchasing;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Inventory\Contracts\StockLedger;
use FountainTrade\Inventory\Contracts\StockMovementInput;
use FountainTrade\Inventory\Contracts\StockMovementReason;
use FountainTrade\Purchasing\Contracts\PurchaseReportSource;
use FountainTrade\Purchasing\Events\PurchaseReceiptReversed;
use FountainTrade\Purchasing\Models\Order;
use FountainTrade\Purchasing\Models\OrderLine;
use FountainTrade\Purchasing\Models\Receipt;
use FountainTrade\Purchasing\Models\ReceiptReversal;
use FountainTrade\Purchasing\Purchasing\LastPurchasePrices;
use FountainTrade\Purchasing\Purchasing\OrderStatus;
use FountainTrade\Purchasing\Tests\Concerns\InteractsWithPurchasingTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

final class PurchaseReceiptReversalTest extends TestCase
{
    use InteractsWithPurchasingTenants;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableFeature('purchasing.orders');
    }

    public function test_reversing_a_receipt_takes_the_stock_back_and_links_the_counter_movement(): void
    {
        [$tenantId, $manager, $location] = $this->readyTenant();
        $receiptId = $this->receive($manager, $location, 'rev-key-0001', '2');

        $this->assertStock($tenantId, $location, '2.000');

        $this->actingAs($manager)
            ->postJson(route('purchasing.receipts.reverse', ['receipt' => $receiptId]), ['reason' => 'Typed 2 instead of 1'])
            ->assertOk()
            ->assertJsonPath('replayed', false)
            ->assertJsonPath('receipt.id', $receiptId)
            ->assertJsonPath('receipt.gross_total', 2540);

        $reversal = ReceiptReversal::withoutTenantScope()->sole();
        $movement = DB::table('inventory_stock_movements')->where('source_type', 'purchasing.receipt_reversal')->sole();

        $this->assertStock($tenantId, $location, '0.000');
        $this->assertSame('adjustment', $movement->reason);
        $this->assertSame('-2.000', $movement->quantity);
        $this->assertSame($reversal->id, (int) $movement->source_id);
        $this->assertSame($receiptId, $reversal->receipt_id);
        $this->assertSame('Typed 2 instead of 1', $reversal->reason);
        $this->assertSame(2540, $reversal->gross_total);
        $this->assertSame(2540, Receipt::withoutTenantScope()->findOrFail($receiptId)->gross_total);
        $this->assertDatabaseHas('core_audit_logs', ['action' => 'purchasing.receipt.reversed', 'subject_id' => $receiptId, 'tenant_id' => $tenantId]);
    }

    public function test_reversing_twice_is_a_replay_without_new_effects(): void
    {
        [$tenantId, $manager, $location] = $this->readyTenant();
        $receiptId = $this->receive($manager, $location, 'rev-key-0001', '2');
        $this->actingAs($manager)->postJson(route('purchasing.receipts.reverse', ['receipt' => $receiptId]), ['reason' => 'first reason'])->assertOk();

        Event::fake([PurchaseReceiptReversed::class]);

        $this->actingAs($manager)
            ->postJson(route('purchasing.receipts.reverse', ['receipt' => $receiptId]), ['reason' => 'second reason'])
            ->assertOk()
            ->assertJsonPath('replayed', true);

        Event::assertNotDispatched(PurchaseReceiptReversed::class);
        $this->assertSame(1, ReceiptReversal::withoutTenantScope()->count());
        $this->assertSame('first reason', ReceiptReversal::withoutTenantScope()->value('reason'));
        $this->assertSame(1, DB::table('inventory_stock_movements')->where('source_type', 'purchasing.receipt_reversal')->count());
        $this->assertStock($tenantId, $location, '0.000');
    }

    public function test_a_reversed_receipt_stops_counting_in_the_report_the_last_price_and_the_delivery_note_check(): void
    {
        [$tenantId, $manager, $location] = $this->readyTenant();
        $supplier = $this->createSupplier($tenantId, ['name' => 'Bean Supplier']);
        $first = $this->receive($manager, $location, 'rev-key-0001', '1', ['supplier_id' => $supplier->id, 'delivery_note_number' => 'DN-7'], '1000');
        $second = $this->receive($manager, $location, 'rev-key-0002', '1', ['supplier_id' => $supplier->id, 'delivery_note_number' => 'DN-8'], '1500');
        $productId = (int) DB::table('catalog_products')->where('sku', 'COF-500')->value('id');
        $prices = $this->app->make(LastPurchasePrices::class);
        $report = $this->app->make(PurchaseReportSource::class);
        $today = CarbonImmutable::now();

        $this->assertSame(1500, $prices->forProducts([$productId])[$productId]->unitCostNet);
        $this->assertCount(2, $report->receiptsBetween($today->subDay(), $today->addDay()));

        $this->actingAs($manager)->postJson(route('purchasing.receipts.reverse', ['receipt' => $second]), ['reason' => 'wrong price'])->assertOk();

        $this->assertSame(1000, $prices->forProducts([$productId])[$productId]->unitCostNet);
        $this->assertSame([$first], array_map(static fn ($row): int => $row->id, $report->receiptsBetween($today->subDay(), $today->addDay())));

        $this->actingAs($manager)
            ->postJson(route('purchasing.receipts.store'), $this->receiptPayload([
                'location_id' => $location,
                'supplier_id' => $supplier->id,
                'delivery_note_number' => 'DN-8',
                'idempotency_key' => 'rev-key-0003',
            ]))
            ->assertCreated();
    }

    public function test_reversing_an_order_receipt_reopens_the_order_quantities_and_status(): void
    {
        [$tenantId, $manager, $location] = $this->readyTenant();
        $supplier = $this->createSupplier($tenantId, ['name' => 'Bean Supplier']);
        $orderId = (int) $this->actingAs($manager)->postJson(route('purchasing.orders.store'), $this->orderPayload($supplier->id, $location))->assertCreated()->json('order.id');
        $this->actingAs($manager)->postJson(route('purchasing.orders.place', ['order' => $orderId]))->assertOk();
        $lineId = (int) OrderLine::withoutTenantScope()->where('order_id', $orderId)->value('id');
        $first = $this->receiveOrder($manager, $orderId, $lineId, 'order-key-0001', '1');
        $second = $this->receiveOrder($manager, $orderId, $lineId, 'order-key-0002', '3');

        $this->assertSame(OrderStatus::Received, Order::withoutTenantScope()->findOrFail($orderId)->status);

        $this->actingAs($manager)->postJson(route('purchasing.receipts.reverse', ['receipt' => $second]), ['reason' => 'delivery refused'])->assertOk();

        $this->assertSame(OrderStatus::PartiallyReceived, Order::withoutTenantScope()->findOrFail($orderId)->status);
        $this->assertSame('1.000', OrderLine::withoutTenantScope()->findOrFail($lineId)->received_quantity);
        $this->assertStock($tenantId, $location, '1.000');
        $this->assertDatabaseHas('core_audit_logs', ['action' => 'purchasing.order.receipt_reversed', 'subject_id' => $orderId]);

        $this->actingAs($manager)->postJson(route('purchasing.receipts.reverse', ['receipt' => $first]), ['reason' => 'delivery refused'])->assertOk();

        $this->assertSame(OrderStatus::Ordered, Order::withoutTenantScope()->findOrFail($orderId)->status);
        $this->assertSame('0.000', OrderLine::withoutTenantScope()->findOrFail($lineId)->received_quantity);
        $this->actingAs($manager)
            ->postJson(route('purchasing.orders.receive', ['order' => $orderId]), ['idempotency_key' => 'order-key-0003', 'lines' => [['order_line_id' => $lineId, 'quantity' => '4']]])
            ->assertCreated()
            ->assertJsonPath('order.status', 'received');
    }

    public function test_a_closed_short_order_keeps_its_status_when_a_receipt_is_reversed(): void
    {
        [$tenantId, $manager, $location] = $this->readyTenant();
        $supplier = $this->createSupplier($tenantId);
        $orderId = (int) $this->actingAs($manager)->postJson(route('purchasing.orders.store'), $this->orderPayload($supplier->id, $location))->json('order.id');
        $this->actingAs($manager)->postJson(route('purchasing.orders.place', ['order' => $orderId]))->assertOk();
        $lineId = (int) OrderLine::withoutTenantScope()->where('order_id', $orderId)->value('id');
        $receiptId = $this->receiveOrder($manager, $orderId, $lineId, 'order-key-0001', '1');
        $this->actingAs($manager)->postJson(route('purchasing.orders.close-short', ['order' => $orderId]), ['reason' => 'supplier stopped'])->assertOk();

        $this->actingAs($manager)->postJson(route('purchasing.receipts.reverse', ['receipt' => $receiptId]), ['reason' => 'wrong goods'])->assertOk();

        $this->assertSame(OrderStatus::ClosedShort, Order::withoutTenantScope()->findOrFail($orderId)->status);
        $this->assertSame('0.000', OrderLine::withoutTenantScope()->findOrFail($lineId)->received_quantity);
        $this->assertStock($tenantId, $location, '0.000');
    }

    public function test_a_receipt_whose_stock_was_already_used_cannot_be_reversed(): void
    {
        [$tenantId, $manager, $location] = $this->readyTenant();
        $receiptId = $this->receive($manager, $location, 'rev-key-0001', '2');
        $productId = (int) DB::table('catalog_products')->where('sku', 'COF-500')->value('id');
        $this->app->make(StockLedger::class)->record(new StockMovementInput($location, $productId, '-1.5', StockMovementReason::Issue));

        $this->actingAs($manager)
            ->postJson(route('purchasing.receipts.reverse', ['receipt' => $receiptId]), ['reason' => 'typed twice'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('receipt');

        $this->assertSame(0, ReceiptReversal::withoutTenantScope()->count());
        $this->assertStock($tenantId, $location, '0.500');
        $this->assertSame(0, DB::table('inventory_stock_movements')->where('source_type', 'purchasing.receipt_reversal')->count());
    }

    public function test_the_reason_is_required_and_bounded(): void
    {
        [, $manager, $location] = $this->readyTenant();
        $receiptId = $this->receive($manager, $location, 'rev-key-0001', '1');
        $route = route('purchasing.receipts.reverse', ['receipt' => $receiptId]);

        $this->actingAs($manager)->postJson($route, [])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->actingAs($manager)->postJson($route, ['reason' => '  ab '])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->actingAs($manager)->postJson($route, ['reason' => str_repeat('x', 501)])->assertUnprocessable()->assertJsonValidationErrors('reason');

        $this->assertSame(0, ReceiptReversal::withoutTenantScope()->count());
    }

    public function test_only_the_roles_with_the_reverse_permission_may_reverse(): void
    {
        [$tenantId, $manager, $location] = $this->readyTenant();
        $receiptId = $this->receive($manager, $location, 'rev-key-0001', '1');
        $route = route('purchasing.receipts.reverse', ['receipt' => $receiptId]);

        foreach ([SystemRole::Cashier, SystemRole::Accountant] as $role) {
            $this->actingAs($this->addMember($tenantId, $role))->postJson($route, ['reason' => 'not allowed'])->assertForbidden();
        }

        $this->assertSame(0, ReceiptReversal::withoutTenantScope()->count());
        $this->assertStock($tenantId, $location, '1.000');
    }

    public function test_another_tenant_cannot_reverse_the_receipt(): void
    {
        [, $manager, $location] = $this->readyTenant();
        $receiptId = $this->receive($manager, $location, 'rev-key-0001', '1');
        [$otherTenant, $otherManager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($otherTenant);

        $this->actingAs($otherManager)
            ->postJson(route('purchasing.receipts.reverse', ['receipt' => $receiptId]), ['reason' => 'not mine'])
            ->assertNotFound();

        $this->assertSame(0, ReceiptReversal::withoutTenantScope()->count());
    }

    public function test_the_receipt_list_marks_the_reversed_receipt(): void
    {
        [, $manager, $location] = $this->readyTenant();
        $receiptId = $this->receive($manager, $location, 'rev-key-0001', '1');
        $this->actingAs($manager)->postJson(route('purchasing.receipts.reverse', ['receipt' => $receiptId]), ['reason' => 'mistake'])->assertOk();

        $this->actingAs($manager)
            ->getJson(route('purchasing.index'))
            ->assertOk()
            ->assertJsonPath('receipts.0.id', $receiptId)
            ->assertJsonPath('receipts.0.reversed_at', fn (?string $value): bool => $value !== null);
    }

    /**
     * @return array{0: int, 1: User, 2: int}
     */
    private function readyTenant(): array
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        $this->createProduct($tenantId);
        $this->actAsTenant($tenantId);

        return [$tenantId, $manager, $location];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function receive(User $manager, int $location, string $key, string $quantity, array $overrides = [], string $unitCost = '1000'): int
    {
        return (int) $this->actingAs($manager)
            ->postJson(route('purchasing.receipts.store'), $this->receiptPayload(array_replace([
                'location_id' => $location,
                'idempotency_key' => $key,
                'lines' => [['product_sku' => 'COF-500', 'quantity' => $quantity, 'unit_cost' => $unitCost, 'vat_rate_bp' => 2700]],
            ], $overrides)))
            ->assertCreated()
            ->json('receipt.id');
    }

    private function receiveOrder(User $manager, int $orderId, int $lineId, string $key, string $quantity): int
    {
        return (int) $this->actingAs($manager)
            ->postJson(route('purchasing.orders.receive', ['order' => $orderId]), ['idempotency_key' => $key, 'lines' => [['order_line_id' => $lineId, 'quantity' => $quantity]]])
            ->assertCreated()
            ->json('receipt.id');
    }

    private function assertStock(int $tenantId, int $location, string $quantity): void
    {
        $this->assertDatabaseHas('inventory_stock_levels', ['tenant_id' => $tenantId, 'location_id' => $location, 'quantity' => $quantity]);
    }
}
