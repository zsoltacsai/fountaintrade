<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Tests;

use Carbon\CarbonImmutable;
use FountainTrade\Channels\Contracts\ChannelOrderReportSource;
use FountainTrade\Channels\Contracts\ConnectionStatus;
use FountainTrade\Channels\Contracts\InvalidChannelOperation;
use FountainTrade\Channels\Events\ChannelOrderApproved;
use FountainTrade\Channels\Events\ChannelOrderRejected;
use FountainTrade\Channels\Models\Order;
use FountainTrade\Channels\Services\OrderApprovalResult;
use FountainTrade\Channels\Services\OrderApprovals;
use FountainTrade\Channels\Services\OrderDeductions;
use FountainTrade\Channels\Tests\Concerns\InteractsWithCatalogProducts;
use FountainTrade\Channels\Tests\Concerns\InteractsWithChannelsTenants;
use FountainTrade\Channels\Tests\Concerns\InteractsWithConnections;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Entitlements\PlanSlug;
use FountainTrade\Inventory\Contracts\StockLedger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class OrderApprovalTest extends TestCase
{
    use InteractsWithCatalogProducts;
    use InteractsWithChannelsTenants;
    use InteractsWithConnections;
    use RefreshDatabase;

    private const string KEY = 'approve-key-0001';

    private int $tenantId;

    private int $connectionId;

    private int $locationId;

    private int $productId;

    private int $otherProductId;

    private OrderApprovals $approvals;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepareConnections();
        $this->enableFeature('channels.orders');
        [$this->tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($this->tenantId);
        $this->actingAs($owner);
        Queue::fake();
        $this->connectionId = $this->connectionIn(ConnectionStatus::Active)->id;
        $this->locationId = (int) DB::table('inventory_locations')->insertGetId([
            'tenant_id' => $this->tenantId, 'code' => 'MAIN', 'name' => 'Main', 'active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('channels_connections')->where('id', $this->connectionId)->update(['fulfilment_location_id' => $this->locationId]);
        $this->productId = $this->catalogProduct($this->tenantId, 'SKU-A');
        $this->otherProductId = $this->catalogProduct($this->tenantId, 'SKU-B');
        $this->setStock($this->productId, '10');
        $this->setStock($this->otherProductId, '10');
        $this->approvals = $this->app->make(OrderApprovals::class);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_the_approval_moves_the_stock_once_per_line_with_the_order_as_source(): void
    {
        $id = $this->order('1', [[$this->productId, '2'], [$this->otherProductId, '3']]);
        Event::fake([ChannelOrderApproved::class]);

        $result = $this->approvals->approve($id, self::KEY);

        $this->assertTrue($result->succeeded());
        $this->assertSame(Order::APPROVED, Order::query()->findOrFail($id)->status);
        $this->assertCount(2, $result->movementIds);
        $this->assertSame(8.0, $this->stock($this->productId));
        $this->assertSame(7.0, $this->stock($this->otherProductId));
        $movement = $this->app->make(StockLedger::class)->history($this->locationId, $this->productId, 5)[0];
        $this->assertSame('channels_order', $movement->sourceType);
        $this->assertSame($id, $movement->sourceId);
        $this->assertSame('channel_sale', $movement->reason->value);
        Event::assertDispatched(ChannelOrderApproved::class, static fn (ChannelOrderApproved $event): bool => $event->orderId === $id);
    }

    public function test_the_number_sent_to_the_shop_does_not_jump_at_the_approval(): void
    {
        $id = $this->order('1', [[$this->productId, '2']]);
        $before = $this->stock($this->productId) - (float) ($this->deductions()[$this->productId] ?? 0);

        $this->approvals->approve($id, self::KEY);

        $after = $this->stock($this->productId) - (float) ($this->deductions()[$this->productId] ?? 0);
        $this->assertSame($before, $after);
        $this->assertSame([], $this->deductions());
    }

    public function test_the_same_key_gives_the_first_result_without_a_new_movement(): void
    {
        $id = $this->order('1', [[$this->productId, '2']]);

        $first = $this->approvals->approve($id, self::KEY);
        $second = $this->approvals->approve($id, self::KEY);

        $this->assertFalse($first->replayed);
        $this->assertTrue($second->replayed);
        $this->assertSame($first->movementIds, $second->movementIds);
        $this->assertSame(8.0, $this->stock($this->productId));
        $this->assertSame(1, DB::table('channels_order_lines')->whereNotNull('stock_movement_id')->count());
    }

    public function test_a_key_used_for_another_order_is_refused(): void
    {
        $first = $this->order('1', [[$this->productId, '1']]);
        $second = $this->order('2', [[$this->productId, '1']]);
        $this->approvals->approve($first, self::KEY);

        $this->assertReason('operation_key_conflict', fn () => $this->approvals->approve($second, self::KEY));
        $this->assertSame(Order::RECEIVED, Order::query()->findOrFail($second)->status);
        $this->assertSame(9.0, $this->stock($this->productId));
    }

    public function test_a_concurrent_use_of_the_same_key_by_another_order_becomes_a_conflict_and_rolls_everything_back(): void
    {
        $first = $this->order('1', [[$this->productId, '2']]);
        $rival = $this->order('2', [[$this->productId, '1']]);
        $taken = false;
        Order::saving(function (Order $order) use ($first, $rival, &$taken): void {
            if (! $taken && $order->id === $first) {
                $taken = true;
                DB::table('channels_orders')->where('id', $rival)->update(['operation_key' => self::KEY]);
            }
        });

        $this->assertReason('operation_key_conflict', fn () => $this->approvals->approve($first, self::KEY));

        $this->assertSame(Order::RECEIVED, Order::query()->findOrFail($first)->status);
        $this->assertSame(10.0, $this->stock($this->productId));
        $this->assertSame(0, DB::table('channels_order_lines')->whereNotNull('stock_movement_id')->count());
    }

    public function test_a_concurrent_use_of_the_same_key_by_a_rejection_becomes_a_conflict(): void
    {
        $first = $this->order('1', [[$this->productId, '2']]);
        $rival = $this->order('2', [[$this->productId, '1']]);
        $taken = false;
        Order::saving(function (Order $order) use ($first, $rival, &$taken): void {
            if (! $taken && $order->id === $first) {
                $taken = true;
                DB::table('channels_orders')->where('id', $rival)->update(['operation_key' => self::KEY]);
            }
        });

        $this->assertReason('operation_key_conflict', fn () => $this->approvals->reject($first, 'No', self::KEY));

        $this->assertSame(Order::RECEIVED, Order::query()->findOrFail($first)->status);
    }

    public function test_a_malformed_key_is_refused(): void
    {
        $id = $this->order('1', [[$this->productId, '1']]);

        $this->assertReason('invalid_operation_key', fn () => $this->approvals->approve($id, 'short'));
        $this->assertReason('invalid_operation_key', fn () => $this->approvals->approve($id, str_repeat('a', 65)));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function blockedStatuses(): iterable
    {
        yield 'needs attention' => [Order::NEEDS_ATTENTION];
        yield 'rejected' => [Order::REJECTED];
        yield 'cancelled' => [Order::CANCELLED];
        yield 'approved' => [Order::APPROVED];
    }

    #[DataProvider('blockedStatuses')]
    public function test_only_a_received_order_can_be_approved(string $status): void
    {
        $id = $this->order('1', [[$this->productId, '1']], $status);

        $this->assertReason('order_not_approvable', fn () => $this->approvals->approve($id, self::KEY));
        $this->assertSame(10.0, $this->stock($this->productId));
    }

    public function test_a_shortage_lists_every_short_line_and_changes_nothing(): void
    {
        $this->setStock($this->productId, '1');
        $this->setStock($this->otherProductId, '2');
        $id = $this->order('1', [[$this->productId, '2'], [$this->otherProductId, '5']]);

        $result = $this->approvals->approve($id, self::KEY);

        $this->assertFalse($result->succeeded());
        $this->assertSame([$this->productId, $this->otherProductId], array_map(static fn ($shortage): int => $shortage->productId, $result->shortages));
        $this->assertSame('2', $result->shortages[0]->requested);
        $this->assertSame('1', $result->shortages[0]->available);
        $order = Order::query()->findOrFail($id);
        $this->assertSame(Order::RECEIVED, $order->status);
        $this->assertNull($order->operation_key);
        $this->assertSame(1.0, $this->stock($this->productId));
        $this->assertSame(0, DB::table('channels_order_lines')->whereNotNull('stock_movement_id')->count());
    }

    public function test_two_lines_of_one_product_are_checked_together(): void
    {
        $this->setStock($this->productId, '3');
        $id = $this->order('1', [[$this->productId, '2'], [$this->productId, '2']]);

        $result = $this->approvals->approve($id, self::KEY);

        $this->assertFalse($result->succeeded());
        $this->assertSame('4', $result->shortages[0]->requested);
        $this->assertSame(3.0, $this->stock($this->productId));
    }

    public function test_a_tampered_quantity_or_total_never_reaches_the_stock(): void
    {
        $negative = $this->order('1', [[$this->productId, '2']]);
        DB::table('channels_order_lines')->where('order_id', $negative)->update(['quantity' => '-5']);
        $skewed = $this->order('2', [[$this->productId, '2']]);
        DB::table('channels_orders')->where('id', $skewed)->update(['gross_total' => 99999]);

        $this->assertReason('order_not_approvable', fn () => $this->approvals->approve($negative, self::KEY));
        $this->assertReason('order_not_approvable', fn () => $this->approvals->approve($skewed, 'approve-key-0002'));
        $this->assertSame(10.0, $this->stock($this->productId));
    }

    public function test_the_connection_needs_a_fulfilment_location(): void
    {
        DB::table('channels_connections')->where('id', $this->connectionId)->update(['fulfilment_location_id' => null]);
        $id = $this->order('1', [[$this->productId, '1']]);

        $this->assertReason('fulfilment_location_missing', fn () => $this->approvals->approve($id, self::KEY));

        DB::table('channels_connection_locations')->insert(['tenant_id' => $this->tenantId, 'connection_id' => $this->connectionId, 'location_id' => $this->locationId, 'created_at' => now(), 'updated_at' => now()]);

        $this->assertTrue($this->approvals->approve($id, self::KEY)->succeeded());
        $this->assertSame($this->locationId, (int) Order::query()->findOrFail($id)->fulfilment_location_id);
    }

    public function test_a_rejection_needs_a_reason_and_moves_no_stock(): void
    {
        $id = $this->order('1', [[$this->productId, '2']]);
        Event::fake([ChannelOrderRejected::class]);

        $this->assertReason('reject_reason_required', fn () => $this->approvals->reject($id, '  ', self::KEY));
        $this->assertReason('reject_reason_required', fn () => $this->approvals->reject($id, str_repeat('a', 501), self::KEY));
        $this->assertSame([$this->productId => '2'], $this->deductions());

        $result = $this->approvals->reject($id, 'Out of range', self::KEY);

        $order = Order::query()->findOrFail($id);
        $this->assertSame(Order::REJECTED, $result->status);
        $this->assertSame('Out of range', $order->reject_reason);
        $this->assertSame(10.0, $this->stock($this->productId));
        $this->assertSame([], $this->deductions());
        Event::assertDispatched(ChannelOrderRejected::class);
        $this->assertTrue($this->approvals->reject($id, 'Out of range', self::KEY)->replayed);
    }

    public function test_an_approved_or_cancelled_order_cannot_be_rejected(): void
    {
        $approved = $this->order('1', [[$this->productId, '1']], Order::APPROVED);
        $cancelled = $this->order('2', [[$this->productId, '1']], Order::CANCELLED);

        $this->assertReason('order_not_rejectable', fn () => $this->approvals->reject($approved, 'x', self::KEY));
        $this->assertReason('order_not_rejectable', fn () => $this->approvals->reject($cancelled, 'x', 'approve-key-0002'));
    }

    public function test_a_batch_reports_every_order_and_a_failure_does_not_stop_the_rest(): void
    {
        $this->setStock($this->otherProductId, '1');
        $good = $this->order('1', [[$this->productId, '1']]);
        $short = $this->order('2', [[$this->otherProductId, '5']]);
        $blocked = $this->order('3', [[$this->productId, '1']], Order::REJECTED);

        $results = $this->approvals->approveMany([$good, $short, $blocked, 99999], 'batch-key-0001');

        $this->assertInstanceOf(OrderApprovalResult::class, $results[$good]);
        $this->assertInstanceOf(OrderApprovalResult::class, $results[$short]);
        $this->assertTrue($results[$good]->succeeded());
        $this->assertFalse($results[$short]->succeeded());
        $this->assertSame('order_not_approvable', $results[$blocked]);
        $this->assertSame('order_not_found', $results[99999]);
        $this->assertSame(Order::APPROVED, Order::query()->findOrFail($good)->status);
        $this->assertSame(Order::RECEIVED, Order::query()->findOrFail($short)->status);
    }

    public function test_a_batch_is_limited_to_fifty_orders(): void
    {
        $this->assertReason('invalid_batch', fn () => $this->approvals->approveMany(range(1, 51), 'batch-key-0001'));
        $this->assertReason('invalid_batch', fn () => $this->approvals->approveMany([], 'batch-key-0001'));
    }

    public function test_a_cashier_and_an_accountant_cannot_approve_or_reject(): void
    {
        $id = $this->order('1', [[$this->productId, '1']]);

        foreach ([SystemRole::Cashier, SystemRole::Accountant] as $role) {
            $this->actingAs($this->addMember($this->tenantId, $role));

            $this->expectedDenied(fn () => $this->approvals->approve($id, self::KEY));
            $this->expectedDenied(fn () => $this->approvals->reject($id, 'no', self::KEY));
            $this->assertSame(Order::RECEIVED, Order::query()->findOrFail($id)->status);
        }

        $this->assertSame(10.0, $this->stock($this->productId));
    }

    public function test_a_manager_can_approve(): void
    {
        $id = $this->order('1', [[$this->productId, '1']]);
        $this->actingAs($this->addMember($this->tenantId, SystemRole::Manager));

        $this->assertTrue($this->approvals->approve($id, self::KEY)->succeeded());
    }

    public function test_the_service_is_closed_without_the_flag_or_the_plan(): void
    {
        $id = $this->order('1', [[$this->productId, '1']]);
        $this->disableFeature('channels.orders');

        $this->assertReason('feature_disabled', fn () => $this->approvals->approve($id, self::KEY));
        $this->assertReason('feature_disabled', fn () => $this->approvals->reject($id, 'x', self::KEY));

        $this->enableFeature('channels.orders');
        [$other, $owner] = $this->tenantWithMember(SystemRole::Owner, PlanSlug::Start);
        $this->actAsTenant($other);
        $this->actingAs($owner);

        $this->assertReason('module_not_entitled', fn () => $this->approvals->approve($id, self::KEY));
    }

    public function test_an_order_of_another_tenant_or_connection_is_not_found(): void
    {
        $id = $this->order('1', [[$this->productId, '1']]);
        $second = $this->connectionIn(ConnectionStatus::Active, 'Second')->id;

        $this->assertReason('order_not_found', fn () => $this->approvals->approve($id, self::KEY, $second));
        $this->assertReason('order_not_found', fn () => $this->approvals->reject($id, 'x', self::KEY, $second));

        [$other, $owner] = $this->tenantWithMember();
        $this->actAsTenant($other);
        $this->actingAs($owner);

        $this->assertReason('order_not_found', fn () => $this->approvals->approve($id, self::KEY));
        $this->assertReason('order_not_found', fn () => $this->approvals->reject($id, 'x', 'approve-key-0002'));
        $this->assertSame(Order::RECEIVED, DB::table('channels_orders')->where('id', $id)->value('status'));
        $this->assertSame(10.0, (float) DB::table('inventory_stock_levels')->where('product_id', $this->productId)->value('quantity'));
    }

    public function test_the_http_approval_answers_the_stock_shortage_with_422_and_the_denied_role_with_403(): void
    {
        $this->setStock($this->productId, '1');
        $id = $this->order('1', [[$this->productId, '2']]);

        $this->postJson(route('channels.orders.approve', $id), ['operation_key' => self::KEY])
            ->assertUnprocessable()
            ->assertJsonPath('status', 'insufficient_stock')
            ->assertJsonPath('shortages.0.product_id', $this->productId);

        $this->setStock($this->productId, '5');
        $this->postJson(route('channels.orders.approve', $id), ['operation_key' => self::KEY])
            ->assertOk()
            ->assertJsonPath('status', 'approved');
        $this->postJson(route('channels.orders.approve', $id), ['operation_key' => self::KEY])
            ->assertOk()
            ->assertJsonPath('replayed', true);

        $this->actingAs($this->addMember($this->tenantId, SystemRole::Cashier));
        $this->postJson(route('channels.orders.approve', $id), ['operation_key' => 'approve-key-0003'])->assertForbidden();
    }

    public function test_the_http_list_and_detail_are_tenant_scoped_and_validated(): void
    {
        $id = $this->order('1', [[$this->productId, '1']]);

        $this->getJson(route('channels.orders.index', ['status' => 'received']))->assertOk()->assertJsonPath('total', 1);
        $this->getJson(route('channels.orders.index', ['per_page' => 1000]))->assertUnprocessable();
        $this->getJson(route('channels.orders.show', $id))->assertOk()->assertJsonPath('data.number', '#1');

        [$other, $owner] = $this->tenantWithMember();
        $this->actAsTenant($other);
        $this->actingAs($owner);

        $this->getJson(route('channels.orders.show', $id))->assertNotFound();
        $this->getJson(route('channels.orders.index'))->assertOk()->assertJsonPath('total', 0);
    }

    public function test_the_report_source_lists_approved_orders_for_the_accountant_only_within_the_tenant(): void
    {
        $id = $this->order('1', [[$this->productId, '1']]);
        $this->approvals->approve($id, self::KEY);
        $this->order('2', [[$this->productId, '1']]);
        $source = $this->app->make(ChannelOrderReportSource::class);

        $this->actingAs($this->addMember($this->tenantId, SystemRole::Accountant));
        $rows = $source->approvedBetween(CarbonImmutable::now()->subDay(), CarbonImmutable::now()->addDay());

        $this->assertCount(1, $rows);
        $this->assertSame($id, $rows[0]->orderId);

        $this->actingAs($this->addMember($this->tenantId, SystemRole::Cashier));
        $this->expectedDenied(fn () => $source->approvedBetween(CarbonImmutable::now()->subDay(), CarbonImmutable::now()->addDay()));

        [$other, $owner] = $this->tenantWithMember();
        $this->actAsTenant($other);
        $this->actingAs($owner);

        $this->assertSame([], $source->approvedBetween(CarbonImmutable::now()->subDay(), CarbonImmutable::now()->addDay()));
    }

    private function expectedDenied(callable $call): void
    {
        try {
            $call();
            $this->fail('The action was not denied.');
        } catch (AuthorizationException) {
            $this->addToAssertionCount(1);
        }
    }

    private function assertReason(string $reason, callable $call): void
    {
        try {
            $call();
            $this->fail('Expected the reason '.$reason);
        } catch (InvalidChannelOperation $exception) {
            $this->assertSame($reason, $exception->reason);
        }
    }

    /**
     * @return array<int, string>
     */
    private function deductions(): array
    {
        return $this->app->make(OrderDeductions::class)->quantitiesFor([$this->productId, $this->otherProductId]);
    }

    private function setStock(int $productId, string $quantity): void
    {
        DB::table('inventory_stock_levels')->updateOrInsert(
            ['tenant_id' => $this->tenantId, 'location_id' => $this->locationId, 'product_id' => $productId],
            ['quantity' => $quantity, 'created_at' => now(), 'updated_at' => now()],
        );
    }

    private function stock(int $productId): float
    {
        return (float) DB::table('inventory_stock_levels')->where('tenant_id', $this->tenantId)->where('location_id', $this->locationId)->where('product_id', $productId)->value('quantity');
    }

    /**
     * @param  list<array{0: int, 1: string}>  $lines
     */
    private function order(string $externalId, array $lines, string $status = Order::RECEIVED): int
    {
        $net = 0;
        $tax = 0;
        $order = new Order;
        $order->forceFill([
            'tenant_id' => $this->tenantId,
            'connection_id' => $this->connectionId,
            'external_id' => $externalId,
            'number' => '#'.$externalId,
            'external_status' => 'processing',
            'status' => $status,
            'currency_code' => 'HUF',
            'net_total' => 0,
            'tax_total' => 0,
            'gross_total' => 0,
            'shipping_gross' => 1270,
            'discount_gross' => 0,
            'prices_include_tax' => true,
            'placed_at' => now(),
            'external_modified_at' => now(),
            'content_hash' => str_repeat('a', 64),
            'last_fetched_at' => now(),
            'version' => 1,
            'source' => 'poll',
            'first_received_at' => now(),
        ])->saveQuietly();

        foreach ($lines as $index => [$productId, $quantity]) {
            $net += 2000;
            $tax += 540;
            DB::table('channels_order_lines')->insert([
                'tenant_id' => $this->tenantId, 'order_id' => $order->id, 'external_line_id' => 'line-'.$index, 'kind' => 'product',
                'external_product_id' => (string) $productId, 'name' => 'Item', 'quantity' => $quantity, 'unit_price_net' => 1000,
                'unit_price_gross' => 1270, 'vat_rate_basis_points' => 2700, 'line_net' => 2000, 'line_tax' => 540, 'line_gross' => 2540,
                'product_id' => $productId, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $order->forceFill(['net_total' => $net + 1000, 'tax_total' => $tax + 270, 'gross_total' => $net + $tax + 1270])->saveQuietly();

        return $order->id;
    }
}
