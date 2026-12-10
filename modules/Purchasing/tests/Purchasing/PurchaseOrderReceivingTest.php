<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Tests\Purchasing;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Purchasing\Events\PurchaseOrderChanged;
use FountainTrade\Purchasing\Events\PurchaseReceived;
use FountainTrade\Purchasing\Models\Order;
use FountainTrade\Purchasing\Models\OrderLine;
use FountainTrade\Purchasing\Models\Receipt;
use FountainTrade\Purchasing\Purchasing\OrderStatus;
use FountainTrade\Purchasing\Tests\Concerns\InteractsWithPurchasingTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class PurchaseOrderReceivingTest extends TestCase
{
    use InteractsWithPurchasingTenants;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableFeature('purchasing.orders');
    }

    public function test_a_partial_receipt_books_the_stock_at_the_ordered_price_and_leaves_the_order_open(): void
    {
        [$tenantId, $manager, $location, $orderId, $lineId] = $this->placedOrder();

        $this->actingAs($manager)
            ->postJson(route('purchasing.orders.receive', ['order' => $orderId]), $this->receivePayload($lineId, '1', ['delivery_note_number' => 'DN-1']))
            ->assertCreated()
            ->assertJsonPath('replayed', false)
            ->assertJsonPath('order.status', 'partially_received')
            ->assertJsonPath('order.can_receive', true)
            ->assertJsonPath('order.lines.0.received_quantity', '1.000')
            ->assertJsonPath('order.lines.0.remaining_quantity', '3.000')
            ->assertJsonPath('receipt.order_id', $orderId)
            ->assertJsonPath('receipt.delivery_note_number', 'DN-1')
            ->assertJsonPath('receipt.net_total', 1000)
            ->assertJsonPath('receipt.vat_total', 270)
            ->assertJsonPath('receipt.gross_total', 1270)
            ->assertJsonPath('receipt.supplier_name', 'Bean Supplier')
            ->assertJsonPath('receipt.lines.0.order_line_id', $lineId);

        $this->assertDatabaseHas('inventory_stock_levels', [
            'tenant_id' => $tenantId,
            'location_id' => $location,
            'quantity' => '1.000',
        ]);
        $this->assertDatabaseHas('inventory_stock_movements', ['reason' => 'receipt', 'quantity' => '1.000']);
        $this->assertSame(OrderStatus::PartiallyReceived, Order::withoutTenantScope()->findOrFail($orderId)->status);
        $this->assertDatabaseHas('core_audit_logs', ['action' => 'purchasing.order.partially_received', 'subject_id' => $orderId]);
        $this->assertDatabaseHas('core_audit_logs', ['action' => 'purchasing.receipt.received', 'tenant_id' => $tenantId]);
    }

    public function test_receiving_the_rest_completes_the_order_and_the_stock_adds_up(): void
    {
        [$tenantId, $manager, $location, $orderId, $lineId] = $this->placedOrder();

        $this->actingAs($manager)
            ->postJson(route('purchasing.orders.receive', ['order' => $orderId]), $this->receivePayload($lineId, '1.5', [], 'rest-key-0001'))
            ->assertCreated()
            ->assertJsonPath('order.status', 'partially_received');
        $this->actingAs($manager)
            ->postJson(route('purchasing.orders.receive', ['order' => $orderId]), $this->receivePayload($lineId, '1,5', [], 'rest-key-0002'))
            ->assertCreated()
            ->assertJsonPath('order.status', 'partially_received')
            ->assertJsonPath('order.lines.0.remaining_quantity', '1.000');

        Event::fake([PurchaseOrderChanged::class]);

        $this->actingAs($manager)
            ->postJson(route('purchasing.orders.receive', ['order' => $orderId]), $this->receivePayload($lineId, '1', [], 'rest-key-0003'))
            ->assertCreated()
            ->assertJsonPath('order.status', 'received')
            ->assertJsonPath('order.can_receive', false)
            ->assertJsonPath('order.lines.0.remaining_quantity', '0.000');

        Event::assertDispatchedTimes(PurchaseOrderChanged::class, 1);
        Event::assertDispatched(
            PurchaseOrderChanged::class,
            static fn (PurchaseOrderChanged $event): bool => $event->action === 'received'
                && $event->previousStatus === 'partially_received'
                && $event->status === 'received',
        );
        $this->assertDatabaseHas('inventory_stock_levels', ['tenant_id' => $tenantId, 'location_id' => $location, 'quantity' => '4.000']);
        $this->assertSame(3, Receipt::withoutTenantScope()->where('order_id', $orderId)->count());
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'purchasing.order.partially_received')->count());
    }

    public function test_one_receipt_can_close_an_order_with_several_lines(): void
    {
        [$tenantId, $manager, , $orderId] = $this->placedOrder(lines: [
            ['product_sku' => 'COF-500', 'quantity' => '2', 'unit_cost' => '1000', 'vat_rate_bp' => 2700],
            ['product_sku' => 'TEA-100', 'quantity' => '3', 'unit_cost' => '500', 'vat_rate_bp' => 500],
        ], extraProducts: [['TEA-100', 'Tea']]);

        $lines = OrderLine::withoutTenantScope()->where('order_id', $orderId)->orderBy('id')->get();

        $this->actingAs($manager)
            ->postJson(route('purchasing.orders.receive', ['order' => $orderId]), [
                'idempotency_key' => 'receipt-key-0001',
                'lines' => [
                    ['order_line_id' => $lines[0]->id, 'quantity' => '2'],
                    ['order_line_id' => $lines[1]->id, 'quantity' => '3'],
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('order.status', 'received')
            ->assertJsonPath('receipt.net_total', 3500)
            ->assertJsonCount(2, 'receipt.lines');

        $this->assertDatabaseHas('inventory_stock_levels', ['tenant_id' => $tenantId, 'quantity' => '2.000']);
        $this->assertDatabaseHas('inventory_stock_levels', ['tenant_id' => $tenantId, 'quantity' => '3.000']);
    }

    public function test_receiving_more_than_is_open_is_rejected_without_any_change(): void
    {
        [, $manager, , $orderId, $lineId] = $this->placedOrder();

        $this->actingAs($manager)
            ->postJson(route('purchasing.orders.receive', ['order' => $orderId]), $this->receivePayload($lineId, '4.001'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['lines']);

        $this->actingAs($manager)
            ->postJson(route('purchasing.orders.receive', ['order' => $orderId]), $this->receivePayload($lineId, '3', [], 'receipt-key-0002'))
            ->assertCreated();
        $this->actingAs($manager)
            ->postJson(route('purchasing.orders.receive', ['order' => $orderId]), $this->receivePayload($lineId, '1.001', [], 'receipt-key-0003'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['lines']);

        $this->assertSame(1, Receipt::withoutTenantScope()->count());
        $this->assertSame('3.000', OrderLine::withoutTenantScope()->findOrFail($lineId)->received_quantity);
        $this->assertSame(1, DB::table('inventory_stock_movements')->count());
        $this->assertSame(OrderStatus::PartiallyReceived, Order::withoutTenantScope()->findOrFail($orderId)->status);
    }

    public function test_two_lines_of_the_same_product_are_received_independently(): void
    {
        [$tenantId, $manager, , $orderId] = $this->placedOrder(lines: [
            ['product_sku' => 'COF-500', 'quantity' => '2', 'unit_cost' => '1000', 'vat_rate_bp' => 2700],
            ['product_sku' => 'COF-500', 'quantity' => '3', 'unit_cost' => '900', 'vat_rate_bp' => 2700],
        ]);
        $lines = OrderLine::withoutTenantScope()->where('order_id', $orderId)->orderBy('id')->get();
        $url = route('purchasing.orders.receive', ['order' => $orderId]);

        $this->actingAs($manager)
            ->postJson($url, $this->receivePayload($lines[0]->id, '1'))
            ->assertCreated()
            ->assertJsonPath('order.status', 'partially_received')
            ->assertJsonPath('order.lines.0.received_quantity', '1.000')
            ->assertJsonPath('order.lines.1.received_quantity', '0.000')
            ->assertJsonPath('receipt.net_total', 1000);

        $this->assertDatabaseHas('inventory_stock_levels', ['tenant_id' => $tenantId, 'quantity' => '1.000']);

        $this->actingAs($manager)
            ->postJson($url, [
                'idempotency_key' => 'same-product-0002',
                'lines' => [
                    ['order_line_id' => $lines[0]->id, 'quantity' => '1'],
                    ['order_line_id' => $lines[1]->id, 'quantity' => '3'],
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('order.status', 'received')
            ->assertJsonPath('receipt.net_total', 3700);

        $this->assertDatabaseHas('inventory_stock_levels', ['tenant_id' => $tenantId, 'quantity' => '5.000']);
        $this->assertSame('2.000', OrderLine::withoutTenantScope()->findOrFail($lines[0]->id)->received_quantity);
        $this->assertSame('3.000', OrderLine::withoutTenantScope()->findOrFail($lines[1]->id)->received_quantity);
    }

    public function test_the_order_receipt_audit_context_carries_the_order_id(): void
    {
        [, $manager, , $orderId, $lineId] = $this->placedOrder();

        $this->actingAs($manager)
            ->postJson(route('purchasing.orders.receive', ['order' => $orderId]), $this->receivePayload($lineId, '1'))
            ->assertCreated();

        $context = json_decode((string) DB::table('core_audit_logs')->where('action', 'purchasing.receipt.received')->value('context'), true);

        $this->assertSame($orderId, $context['order_id']);
    }

    public function test_a_stock_failure_on_a_later_line_rolls_back_the_whole_receipt(): void
    {
        [$tenantId, $manager, $location, $orderId] = $this->placedOrder(lines: [
            ['product_sku' => 'COF-500', 'quantity' => '2', 'unit_cost' => '1000', 'vat_rate_bp' => 2700],
            ['product_sku' => 'TEA-100', 'quantity' => '3', 'unit_cost' => '500', 'vat_rate_bp' => 500],
        ], extraProducts: [['TEA-100', 'Tea']]);
        $lines = OrderLine::withoutTenantScope()->where('order_id', $orderId)->orderBy('id')->get();
        DB::table('inventory_stock_levels')->insert([
            'tenant_id' => $tenantId,
            'location_id' => $location,
            'product_id' => $lines[1]->product_id,
            'quantity' => '999999999.000',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($manager)
            ->postJson(route('purchasing.orders.receive', ['order' => $orderId]), [
                'idempotency_key' => 'receipt-key-0004',
                'lines' => [
                    ['order_line_id' => $lines[0]->id, 'quantity' => '2'],
                    ['order_line_id' => $lines[1]->id, 'quantity' => '3'],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['lines']);

        $this->assertSame(0, Receipt::withoutTenantScope()->count());
        $this->assertSame(0, DB::table('purchasing_receipt_lines')->count());
        $this->assertSame(0, DB::table('inventory_stock_movements')->count());
        $this->assertSame(1, DB::table('inventory_stock_levels')->count());
        $this->assertSame('0.000', OrderLine::withoutTenantScope()->findOrFail($lines[0]->id)->received_quantity);
        $this->assertSame(OrderStatus::Ordered, Order::withoutTenantScope()->findOrFail($orderId)->status);
    }

    public function test_repeating_a_receipt_with_the_same_key_returns_the_original_and_books_nothing_twice(): void
    {
        [, $manager, , $orderId, $lineId] = $this->placedOrder();
        $payload = $this->receivePayload($lineId, '2', ['delivery_note_number' => 'DN-7']);

        $first = $this->actingAs($manager)
            ->postJson(route('purchasing.orders.receive', ['order' => $orderId]), $payload)
            ->assertCreated()
            ->json();

        Event::fake([PurchaseOrderChanged::class, PurchaseReceived::class]);

        $second = $this->actingAs($manager)
            ->postJson(route('purchasing.orders.receive', ['order' => $orderId]), $payload)
            ->assertOk()
            ->assertJsonPath('replayed', true)
            ->assertJsonPath('order.lines.0.received_quantity', '2.000')
            ->json();

        $this->assertSame($first['receipt']['id'], $second['receipt']['id']);
        Event::assertNothingDispatched();
        $this->assertSame(1, Receipt::withoutTenantScope()->count());
        $this->assertSame(1, DB::table('inventory_stock_movements')->count());
        $this->assertDatabaseHas('inventory_stock_levels', ['quantity' => '2.000']);
    }

    public function test_the_key_can_come_from_the_idempotency_key_header(): void
    {
        [, $manager, , $orderId, $lineId] = $this->placedOrder();
        $payload = $this->receivePayload($lineId, '1');
        unset($payload['idempotency_key']);

        $this->actingAs($manager)
            ->postJson(route('purchasing.orders.receive', ['order' => $orderId]), $payload, ['Idempotency-Key' => 'header-key-0001'])
            ->assertCreated();
        $this->actingAs($manager)
            ->postJson(route('purchasing.orders.receive', ['order' => $orderId]), $payload, ['Idempotency-Key' => 'header-key-0001'])
            ->assertOk()
            ->assertJsonPath('replayed', true);

        $this->assertSame(1, Receipt::withoutTenantScope()->count());
    }

    public function test_the_same_key_with_a_different_payload_is_a_conflict(): void
    {
        [, $manager, , $orderId, $lineId] = $this->placedOrder();

        $this->actingAs($manager)
            ->postJson(route('purchasing.orders.receive', ['order' => $orderId]), $this->receivePayload($lineId, '1', [], 'conflict-key-1'))
            ->assertCreated();
        $this->actingAs($manager)
            ->postJson(route('purchasing.orders.receive', ['order' => $orderId]), $this->receivePayload($lineId, '2', [], 'conflict-key-1'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['idempotency_key']);

        $this->assertSame(1, Receipt::withoutTenantScope()->count());
        $this->assertSame('1.000', OrderLine::withoutTenantScope()->findOrFail($lineId)->received_quantity);
    }

    public function test_the_same_key_in_another_workspace_is_not_a_replay(): void
    {
        [, $manager, , $orderId, $lineId] = $this->placedOrder();
        $this->actingAs($manager)
            ->postJson(route('purchasing.orders.receive', ['order' => $orderId]), $this->receivePayload($lineId, '1', [], 'shared-key-0001'))
            ->assertCreated();

        [$otherTenant, $otherManager, , $otherOrder, $otherLine] = $this->placedOrder(sku: 'COF-500');

        $this->actingAs($otherManager)
            ->postJson(route('purchasing.orders.receive', ['order' => $otherOrder]), $this->receivePayload($otherLine, '1', [], 'shared-key-0001'))
            ->assertCreated()
            ->assertJsonPath('replayed', false);

        $this->assertSame(2, Receipt::withoutTenantScope()->count());
        $this->assertSame(1, Receipt::withoutTenantScope()->where('tenant_id', $otherTenant)->count());
    }

    public function test_the_receipt_needs_a_valid_key_and_valid_lines(): void
    {
        [, $manager, , $orderId, $lineId] = $this->placedOrder();
        $url = route('purchasing.orders.receive', ['order' => $orderId]);

        $missing = $this->receivePayload($lineId, '1');
        unset($missing['idempotency_key']);

        $this->actingAs($manager)->postJson($url, $missing)->assertUnprocessable()->assertJsonValidationErrors(['idempotency_key']);
        $this->actingAs($manager)->postJson($url, $this->receivePayload($lineId, '1', ['idempotency_key' => 'short']))->assertUnprocessable()->assertJsonValidationErrors(['idempotency_key']);
        $this->actingAs($manager)->postJson($url, $this->receivePayload($lineId, '0'))->assertUnprocessable()->assertJsonValidationErrors(['lines.0.quantity']);
        $this->actingAs($manager)->postJson($url, $this->receivePayload($lineId, '-1'))->assertUnprocessable()->assertJsonValidationErrors(['lines.0.quantity']);
        $this->actingAs($manager)->postJson($url, $this->receivePayload($lineId, 'abc'))->assertUnprocessable()->assertJsonValidationErrors(['lines.0.quantity']);
        $this->actingAs($manager)->postJson($url, array_replace($this->receivePayload($lineId, '1'), ['lines' => []]))->assertUnprocessable()->assertJsonValidationErrors(['lines']);
        $this->actingAs($manager)->postJson($url, array_replace($this->receivePayload($lineId, '1'), ['lines' => [
            ['order_line_id' => $lineId, 'quantity' => '1'],
            ['order_line_id' => $lineId, 'quantity' => '1'],
        ]]))->assertUnprocessable()->assertJsonValidationErrors(['lines']);

        $this->assertSame(0, Receipt::withoutTenantScope()->count());
    }

    public function test_a_line_of_another_order_is_rejected(): void
    {
        [$tenantId, $manager, $location, $orderId] = $this->placedOrder();
        $supplier = Order::withoutTenantScope()->findOrFail($orderId)->supplier_id;
        $otherOrder = (int) $this->actingAs($manager)
            ->postJson(route('purchasing.orders.store'), $this->orderPayload((int) $supplier, $location))
            ->json('order.id');
        $foreignLine = (int) OrderLine::withoutTenantScope()->where('order_id', $otherOrder)->value('id');

        $this->actingAs($manager)
            ->postJson(route('purchasing.orders.receive', ['order' => $orderId]), $this->receivePayload($foreignLine, '1'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['lines']);
        $this->actingAs($manager)
            ->postJson(route('purchasing.orders.receive', ['order' => $orderId]), $this->receivePayload(999999, '1', [], 'receipt-key-0009'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['lines']);

        $this->assertSame($tenantId, Order::withoutTenantScope()->findOrFail($orderId)->tenant_id);
        $this->assertSame(0, Receipt::withoutTenantScope()->count());
    }

    /**
     * @return iterable<string, array{OrderStatus}>
     */
    public static function closedStatuses(): iterable
    {
        yield 'draft' => [OrderStatus::Draft];
        yield 'received' => [OrderStatus::Received];
        yield 'cancelled' => [OrderStatus::Cancelled];
    }

    #[DataProvider('closedStatuses')]
    public function test_only_an_ordered_or_partially_received_order_can_be_received(OrderStatus $status): void
    {
        [, $manager, , $orderId, $lineId] = $this->placedOrder();
        DB::table('purchasing_orders')->where('id', $orderId)->update(['status' => $status->value]);

        $this->actingAs($manager)
            ->postJson(route('purchasing.orders.receive', ['order' => $orderId]), $this->receivePayload($lineId, '1'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['order']);

        $this->assertSame(0, Receipt::withoutTenantScope()->count());
        $this->assertSame(0, DB::table('inventory_stock_movements')->count());
    }

    public function test_an_inactive_location_or_product_blocks_the_receipt(): void
    {
        [, $manager, $location, $orderId, $lineId] = $this->placedOrder();
        $url = route('purchasing.orders.receive', ['order' => $orderId]);

        DB::table('inventory_locations')->where('id', $location)->update(['active' => false]);
        $this->actingAs($manager)->postJson($url, $this->receivePayload($lineId, '1'))
            ->assertUnprocessable()->assertJsonValidationErrors(['location_id']);

        DB::table('inventory_locations')->where('id', $location)->update(['active' => true]);
        DB::table('catalog_products')->where('sku', 'COF-500')->update(['active' => false]);
        $this->actingAs($manager)->postJson($url, $this->receivePayload($lineId, '1', [], 'receipt-key-0010'))
            ->assertUnprocessable()->assertJsonValidationErrors(['lines']);

        $this->assertSame(0, Receipt::withoutTenantScope()->count());
    }

    public function test_the_receipt_keeps_the_price_of_the_order_even_if_the_supplier_is_renamed(): void
    {
        [, $manager, , $orderId, $lineId] = $this->placedOrder(lines: [
            ['product_sku' => 'COF-500', 'quantity' => '0.5', 'unit_cost' => '1001', 'vat_rate_bp' => 2700],
        ]);
        DB::table('purchasing_suppliers')->update(['name' => 'Renamed']);

        $this->actingAs($manager)
            ->postJson(route('purchasing.orders.receive', ['order' => $orderId]), $this->receivePayload($lineId, '0.5'))
            ->assertCreated()
            ->assertJsonPath('receipt.net_total', 501)
            ->assertJsonPath('receipt.supplier_name', 'Bean Supplier')
            ->assertJsonPath('order.status', 'received');
    }

    public function test_the_receiving_route_is_hidden_while_the_feature_flag_is_off(): void
    {
        [, $manager, , $orderId, $lineId] = $this->placedOrder();
        $this->disableFeature('purchasing.orders');

        $this->actingAs($manager)
            ->postJson(route('purchasing.orders.receive', ['order' => $orderId]), $this->receivePayload($lineId, '1'))
            ->assertNotFound();

        $this->assertSame(0, Receipt::withoutTenantScope()->count());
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
    public function test_receiving_follows_the_purchasing_manage_permission(SystemRole $role, bool $allowed): void
    {
        [$tenantId, , , $orderId, $lineId] = $this->placedOrder();
        $member = $this->memberOf($tenantId, $role);

        $response = $this->actingAs($member)
            ->postJson(route('purchasing.orders.receive', ['order' => $orderId]), $this->receivePayload($lineId, '1'));

        if ($allowed) {
            $response->assertCreated();
        } else {
            $response->assertForbidden();
            $this->assertSame(0, Receipt::withoutTenantScope()->count());
        }
    }

    public function test_another_workspace_cannot_receive_the_order(): void
    {
        [, , , $orderId, $lineId] = $this->placedOrder();
        [$otherTenant, $otherManager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($otherTenant);

        $this->actingAs($otherManager)
            ->postJson(route('purchasing.orders.receive', ['order' => $orderId]), $this->receivePayload($lineId, '1'))
            ->assertNotFound();

        $this->assertSame(0, Receipt::withoutTenantScope()->count());
        $this->assertSame('0.000', OrderLine::withoutTenantScope()->findOrFail($lineId)->received_quantity);
    }

    public function test_a_standalone_receipt_is_idempotent_when_a_key_is_sent_and_still_works_without_one(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        $this->createProduct($tenantId);
        $this->actAsTenant($tenantId);
        $payload = $this->receiptPayload(['location_id' => $location, 'idempotency_key' => 'standalone-key-1', 'delivery_note_number' => 'DN-9']);

        $this->actingAs($manager)->postJson(route('purchasing.receipts.store'), $payload)
            ->assertCreated()
            ->assertJsonPath('receipt.delivery_note_number', 'DN-9')
            ->assertJsonPath('receipt.order_id', null);
        $this->actingAs($manager)->postJson(route('purchasing.receipts.store'), $payload)
            ->assertOk()
            ->assertJsonPath('replayed', true);
        $this->actingAs($manager)->postJson(route('purchasing.receipts.store'), array_replace($payload, ['note' => 'Other']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['idempotency_key']);

        $this->assertSame(1, Receipt::withoutTenantScope()->count());

        $without = $this->receiptPayload(['location_id' => $location]);
        $this->actingAs($manager)->postJson(route('purchasing.receipts.store'), $without)->assertCreated();
        $this->actingAs($manager)->postJson(route('purchasing.receipts.store'), $without)->assertCreated();

        $this->assertSame(3, Receipt::withoutTenantScope()->count());
    }

    public function test_a_standalone_receipt_is_a_replay_regardless_of_line_order_and_number_format(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        $this->createProduct($tenantId);
        $this->createProduct($tenantId, 'TEA-100', 'Tea');
        $this->actAsTenant($tenantId);
        $coffee = ['product_sku' => 'COF-500', 'quantity' => '2', 'unit_cost' => '1000', 'vat_rate_bp' => 2700];
        $tea = ['product_sku' => 'TEA-100', 'quantity' => '1,5', 'unit_cost' => '500,5', 'vat_rate_bp' => 500];
        $teaAgain = ['product_sku' => ' TEA-100 ', 'quantity' => '1.500', 'unit_cost' => '500.50', 'vat_rate_bp' => 500];
        $first = $this->receiptPayload(['location_id' => $location, 'idempotency_key' => 'standalone-key-2', 'lines' => [$coffee, $tea]]);
        $reordered = $this->receiptPayload(['location_id' => $location, 'idempotency_key' => 'standalone-key-2', 'lines' => [$teaAgain, $coffee]]);

        $id = $this->actingAs($manager)->postJson(route('purchasing.receipts.store'), $first)->assertCreated()->json('receipt.id');
        $this->actingAs($manager)->postJson(route('purchasing.receipts.store'), $reordered)
            ->assertOk()
            ->assertJsonPath('replayed', true)
            ->assertJsonPath('receipt.id', $id);

        $changed = $this->receiptPayload(['location_id' => $location, 'idempotency_key' => 'standalone-key-2', 'lines' => [$coffee, array_replace($tea, ['quantity' => '2'])]]);
        $this->actingAs($manager)->postJson(route('purchasing.receipts.store'), $changed)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['idempotency_key']);

        $this->assertSame(1, Receipt::withoutTenantScope()->count());
        $this->assertSame(2, DB::table('inventory_stock_movements')->count());
    }

    public function test_the_order_list_exposes_the_received_quantities_with_a_constant_query_count(): void
    {
        [$tenantId, $manager, $location, $orderId, $lineId] = $this->placedOrder();
        $supplier = (int) Order::withoutTenantScope()->findOrFail($orderId)->supplier_id;
        $this->actingAs($manager)
            ->postJson(route('purchasing.orders.receive', ['order' => $orderId]), $this->receivePayload($lineId, '1'))
            ->assertCreated();

        $queriesFor = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson(route('purchasing.orders.index'))->assertOk();
            $count = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $count;
        };
        $this->actingAs($manager)->getJson(route('purchasing.orders.index'))
            ->assertOk()
            ->assertJsonPath('orders.0.can_receive', true)
            ->assertJsonPath('orders.0.lines.0.received_quantity', '1.000')
            ->assertJsonPath('orders.0.lines.0.remaining_quantity', '3.000');
        $few = $queriesFor();

        for ($i = 0; $i < 10; $i++) {
            $this->actingAs($manager)->postJson(route('purchasing.orders.store'), $this->orderPayload($supplier, $location))->assertCreated();
        }

        $this->assertSame($few, $queriesFor());
        $this->assertSame($tenantId, Order::withoutTenantScope()->findOrFail($orderId)->tenant_id);
    }

    private function memberOf(int $tenantId, SystemRole $role): User
    {
        [$otherTenant, $user] = $this->tenantWithMember($role);
        DB::table('core_tenant_user')->where('tenant_id', $otherTenant)->where('user_id', $user->id)->update(['tenant_id' => $tenantId]);
        DB::table('core_model_has_roles')->where('tenant_id', $otherTenant)->where('model_id', $user->id)->update(['tenant_id' => $tenantId]);
        $this->actAsTenant($tenantId);

        return $user;
    }

    /**
     * @param  list<array<string, mixed>>|null  $lines
     * @param  list<array{string, string}>  $extraProducts
     * @return array{0: int, 1: User, 2: int, 3: int, 4: int}
     */
    private function placedOrder(?array $lines = null, array $extraProducts = [], string $sku = 'COF-500'): array
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        $supplier = $this->createSupplier($tenantId, ['name' => 'Bean Supplier']);
        $this->createProduct($tenantId, $sku);

        foreach ($extraProducts as [$extraSku, $extraName]) {
            $this->createProduct($tenantId, $extraSku, $extraName);
        }

        $this->actAsTenant($tenantId);
        $overrides = $lines === null ? [] : ['lines' => $lines];

        $orderId = (int) $this->actingAs($manager)
            ->postJson(route('purchasing.orders.store'), $this->orderPayload($supplier->id, $location, $overrides))
            ->assertCreated()
            ->json('order.id');
        $this->actingAs($manager)->postJson(route('purchasing.orders.place', ['order' => $orderId]))->assertOk();
        $lineId = (int) OrderLine::withoutTenantScope()->where('order_id', $orderId)->orderBy('id')->value('id');

        return [$tenantId, $manager, $location, $orderId, $lineId];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function receivePayload(int $lineId, string $quantity, array $overrides = [], ?string $key = null): array
    {
        return array_replace([
            'idempotency_key' => $key ?? 'receipt-'.$lineId.'-'.preg_replace('/[^0-9a-z]/i', '_', $quantity),
            'note' => 'Truck 1',
            'lines' => [['order_line_id' => $lineId, 'quantity' => $quantity]],
        ], $overrides);
    }
}
