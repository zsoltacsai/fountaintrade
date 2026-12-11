<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Tests\Purchasing;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Purchasing\Models\Order;
use FountainTrade\Purchasing\Models\OrderLine;
use FountainTrade\Purchasing\Privacy\ExpiredReceiptAnonymizer;
use FountainTrade\Purchasing\Purchasing\OrderStatus;
use FountainTrade\Purchasing\Tests\Concerns\InteractsWithPurchasingTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class PurchaseOrderShortCloseTest extends TestCase
{
    use InteractsWithPurchasingTenants;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableFeature('purchasing.orders');
    }

    public function test_closing_with_a_shortfall_keeps_the_received_part_and_records_who_and_why(): void
    {
        [$tenantId, $manager, $location, $orderId] = $this->partiallyReceivedOrder();

        $this->actingAs($manager)
            ->postJson(route('purchasing.orders.close-short', ['order' => $orderId]), ['reason' => '  Supplier discontinued the rest  '])
            ->assertOk()
            ->assertJsonPath('order.status', 'closed_short')
            ->assertJsonPath('order.close_reason', 'Supplier discontinued the rest')
            ->assertJsonPath('order.can_receive', false)
            ->assertJsonPath('order.can_cancel', false)
            ->assertJsonPath('order.can_close_short', false)
            ->assertJsonPath('order.lines.0.received_quantity', '1.000')
            ->assertJsonPath('order.lines.0.remaining_quantity', '3.000');

        $order = Order::withoutTenantScope()->findOrFail($orderId);
        $this->assertSame(OrderStatus::ClosedShort, $order->status);
        $this->assertSame($manager->id, $order->closed_by);
        $this->assertNotNull($order->closed_at);
        $this->assertDatabaseHas('inventory_stock_levels', ['tenant_id' => $tenantId, 'location_id' => $location, 'quantity' => '1.000']);
        $this->assertSame(1, DB::table('purchasing_receipts')->where('order_id', $orderId)->count());

        $audit = DB::table('core_audit_logs')->where('action', 'purchasing.order.closed_short')->first();
        $this->assertNotNull($audit);
        $this->assertSame($orderId, (int) $audit->subject_id);
        $context = json_decode((string) $audit->context, true);
        $this->assertSame('Supplier discontinued the rest', $context['reason']);
        $this->assertSame('partially_received', $context['previous_status']);
        $this->assertSame('closed_short', $context['status']);
        $this->assertSame($manager->id, $context['actor_id']);
    }

    public function test_closing_twice_is_idempotent_and_logs_once(): void
    {
        [, $manager, , $orderId] = $this->partiallyReceivedOrder();

        $this->actingAs($manager)->postJson(route('purchasing.orders.close-short', ['order' => $orderId]), ['reason' => 'First reason'])->assertOk();
        $this->actingAs($manager)
            ->postJson(route('purchasing.orders.close-short', ['order' => $orderId]), ['reason' => 'Second reason'])
            ->assertOk()
            ->assertJsonPath('order.close_reason', 'First reason');

        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'purchasing.order.closed_short')->count());
    }

    #[DataProvider('invalidReasons')]
    public function test_a_reason_is_required(mixed $reason): void
    {
        [, $manager, , $orderId] = $this->partiallyReceivedOrder();

        $this->actingAs($manager)
            ->postJson(route('purchasing.orders.close-short', ['order' => $orderId]), ['reason' => $reason])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['reason']);

        $this->assertSame(OrderStatus::PartiallyReceived, Order::withoutTenantScope()->findOrFail($orderId)->status);
        $this->assertSame(0, DB::table('core_audit_logs')->where('action', 'purchasing.order.closed_short')->count());
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function invalidReasons(): iterable
    {
        yield 'missing' => [null];
        yield 'blank' => ['   '];
        yield 'too short' => ['ab'];
        yield 'too long' => [str_repeat('x', 501)];
    }

    public function test_only_a_partially_received_order_can_be_closed_with_a_shortfall(): void
    {
        [$tenantId, $manager, $location, $orderId] = $this->partiallyReceivedOrder();
        $supplierId = (int) Order::withoutTenantScope()->findOrFail($orderId)->supplier_id;

        $draftId = (int) $this->actingAs($manager)
            ->postJson(route('purchasing.orders.store'), $this->orderPayload($supplierId, $location))
            ->json('order.id');
        $placedId = $this->placeNewOrder($manager, $supplierId, $location);
        $cancelledId = $this->placeNewOrder($manager, $supplierId, $location);
        $this->actingAs($manager)->postJson(route('purchasing.orders.cancel', ['order' => $cancelledId]))->assertOk();
        $receivedId = $this->placeNewOrder($manager, $supplierId, $location);
        $lineId = (int) OrderLine::withoutTenantScope()->where('order_id', $receivedId)->value('id');
        $this->actingAs($manager)
            ->postJson(route('purchasing.orders.receive', ['order' => $receivedId]), [
                'idempotency_key' => 'full-receipt-0001',
                'lines' => [['order_line_id' => $lineId, 'quantity' => '4']],
            ])
            ->assertCreated()
            ->assertJsonPath('order.status', 'received');

        foreach ([$draftId, $placedId, $cancelledId, $receivedId] as $id) {
            $this->actingAs($manager)
                ->postJson(route('purchasing.orders.close-short', ['order' => $id]), ['reason' => 'Not allowed here'])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['order']);
        }

        $this->assertSame(0, DB::table('purchasing_orders')->where('tenant_id', $tenantId)->whereNotNull('closed_at')->count());
    }

    public function test_a_closed_order_can_no_longer_be_received_or_cancelled(): void
    {
        [, $manager, , $orderId, $lineId] = $this->partiallyReceivedOrder();

        $this->actingAs($manager)->postJson(route('purchasing.orders.close-short', ['order' => $orderId]), ['reason' => 'Short delivery'])->assertOk();

        $this->actingAs($manager)
            ->postJson(route('purchasing.orders.receive', ['order' => $orderId]), [
                'idempotency_key' => 'late-receipt-0001',
                'lines' => [['order_line_id' => $lineId, 'quantity' => '1']],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['order']);
        $this->actingAs($manager)
            ->postJson(route('purchasing.orders.cancel', ['order' => $orderId]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['order']);
    }

    public function test_a_closed_order_is_listed_under_its_status_filter(): void
    {
        [, $manager, , $orderId] = $this->partiallyReceivedOrder();

        $this->actingAs($manager)->postJson(route('purchasing.orders.close-short', ['order' => $orderId]), ['reason' => 'Short delivery'])->assertOk();

        $this->actingAs($manager)
            ->getJson(route('purchasing.orders.index', ['status' => 'closed_short']))
            ->assertOk()
            ->assertJsonCount(1, 'orders')
            ->assertJsonPath('orders.0.id', $orderId)
            ->assertJsonPath('orders.0.close_reason', 'Short delivery');
        $this->actingAs($manager)
            ->getJson(route('purchasing.orders.index', ['status' => 'partially_received']))
            ->assertOk()
            ->assertJsonCount(0, 'orders');
    }

    #[DataProvider('roles')]
    public function test_the_close_permission_follows_the_role(SystemRole $role, bool $allowed): void
    {
        [$tenantId, $manager, $location, $orderId] = $this->partiallyReceivedOrder();
        $actor = $this->addMember($tenantId, $role);
        $this->assertNotSame($manager->id, $actor->id);

        $response = $this->actingAs($actor)->postJson(route('purchasing.orders.close-short', ['order' => $orderId]), ['reason' => 'Short delivery']);

        if ($allowed) {
            $response->assertOk();
        } else {
            $response->assertForbidden();
            $this->assertSame(OrderStatus::PartiallyReceived, Order::withoutTenantScope()->findOrFail($orderId)->status);
        }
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

    public function test_the_feature_flag_gates_the_route(): void
    {
        [, $manager, , $orderId] = $this->partiallyReceivedOrder();
        $this->disableFeature('purchasing.orders');

        $this->actingAs($manager)
            ->postJson(route('purchasing.orders.close-short', ['order' => $orderId]), ['reason' => 'Short delivery'])
            ->assertNotFound();
    }

    public function test_another_tenants_order_cannot_be_closed(): void
    {
        [, $manager, , $orderId] = $this->partiallyReceivedOrder();
        [$otherTenant, $otherManager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($otherTenant);

        $this->actingAs($otherManager)
            ->postJson(route('purchasing.orders.close-short', ['order' => $orderId]), ['reason' => 'Short delivery'])
            ->assertNotFound();

        $this->assertSame(OrderStatus::PartiallyReceived, Order::withoutTenantScope()->findOrFail($orderId)->status);
        $this->assertNotSame($manager->id, $otherManager->id);
    }

    public function test_the_retention_anonymizer_clears_the_close_reason_and_the_closing_user(): void
    {
        [$tenantId, $manager, , $orderId] = $this->partiallyReceivedOrder();

        $this->actingAs($manager)->postJson(route('purchasing.orders.close-short', ['order' => $orderId]), ['reason' => 'Call Jane at the depot'])->assertOk();
        DB::table('purchasing_orders')->where('id', $orderId)->update(['created_at' => '2020-01-01 00:00:00']);

        $this->app->make(ExpiredReceiptAnonymizer::class)->anonymizeBefore($tenantId, CarbonImmutable::parse('2021-01-01'));

        $order = Order::withoutTenantScope()->findOrFail($orderId);
        $this->assertNull($order->close_reason);
        $this->assertNull($order->closed_by);
        $this->assertSame(OrderStatus::ClosedShort, $order->status);
        $this->assertNotNull($order->closed_at);
    }

    /**
     * @return array{0: int, 1: User, 2: int, 3: int, 4: int}
     */
    private function partiallyReceivedOrder(): array
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        $supplier = $this->createSupplier($tenantId, ['name' => 'Bean Supplier']);
        $this->createProduct($tenantId);
        $this->actAsTenant($tenantId);

        $orderId = $this->placeNewOrder($manager, $supplier->id, $location);
        $lineId = (int) OrderLine::withoutTenantScope()->where('order_id', $orderId)->orderBy('id')->value('id');
        $this->actingAs($manager)
            ->postJson(route('purchasing.orders.receive', ['order' => $orderId]), [
                'idempotency_key' => 'first-receipt-'.$orderId,
                'lines' => [['order_line_id' => $lineId, 'quantity' => '1']],
            ])
            ->assertCreated()
            ->assertJsonPath('order.status', 'partially_received');

        return [$tenantId, $manager, $location, $orderId, $lineId];
    }

    private function placeNewOrder(User $manager, int $supplierId, int $location): int
    {
        $orderId = (int) $this->actingAs($manager)
            ->postJson(route('purchasing.orders.store'), $this->orderPayload($supplierId, $location))
            ->assertCreated()
            ->json('order.id');
        $this->actingAs($manager)->postJson(route('purchasing.orders.place', ['order' => $orderId]))->assertOk();

        return $orderId;
    }
}
