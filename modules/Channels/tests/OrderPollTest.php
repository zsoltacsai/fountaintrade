<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Tests;

use Carbon\CarbonImmutable;
use FountainTrade\Channels\Contracts\ConnectionStatus;
use FountainTrade\Channels\Contracts\ConnectorFailureReason;
use FountainTrade\Channels\Contracts\ConnectorRegistry;
use FountainTrade\Channels\Contracts\RemoteOrder;
use FountainTrade\Channels\Contracts\RemoteOrderLine;
use FountainTrade\Channels\Contracts\Testing\StoreScenario;
use FountainTrade\Channels\Jobs\PollOrders;
use FountainTrade\Channels\Models\Connection;
use FountainTrade\Channels\Models\Order;
use FountainTrade\Channels\Services\OrderPoller;
use FountainTrade\Channels\Services\OrderScheduler;
use FountainTrade\Channels\Tests\Concerns\InteractsWithChannelsTenants;
use FountainTrade\Channels\Tests\Concerns\InteractsWithConnections;
use FountainTrade\Channels\Tests\Support\FakeConnector;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

final class OrderPollTest extends TestCase
{
    use InteractsWithChannelsTenants;
    use InteractsWithConnections;
    use RefreshDatabase;

    private int $tenantId;

    private int $connectionId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed('FountainTrade\Core\Database\Seeders\CountryVatSeeder');
        $this->prepareConnections();
        $this->enableFeature('channels.orders');
        [$this->tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($this->tenantId);
        $this->actingAs($owner);
        Queue::fake();
        $this->connectionId = $this->connectionIn(ConnectionStatus::Active)->id;
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_the_poll_imports_orders_without_any_webhook(): void
    {
        $this->shop([$this->order('1', '-2 hours'), $this->order('2', '-1 hour')]);

        $this->assertSame(2, $this->poller()->run($this->connectionId));
        $this->assertSame(2, Order::query()->count());
        $this->assertSame(0, DB::table('channels_inbound_events')->count());
    }

    public function test_the_cursor_moves_to_the_newest_order_and_a_second_run_adds_no_version(): void
    {
        $this->shop([$this->order('1', '-2 hours'), $this->order('2', '-1 hour')]);
        $this->poller()->run($this->connectionId);

        $cursor = CarbonImmutable::parse((string) DB::table('channels_sync_cursors')->where('stream', 'orders')->value('cursor'));
        $this->assertLessThan(5, abs(CarbonImmutable::now()->subHour()->getTimestamp() - $cursor->getTimestamp()));

        $this->poller()->run($this->connectionId);

        $this->assertSame([1, 1], Order::query()->orderBy('id')->pluck('version')->all());
    }

    public function test_a_throttled_run_leaves_the_cursor_so_that_nothing_is_lost(): void
    {
        config()->set('channels.orders_per_hour', 1);
        $this->shop([$this->order('1', '-2 hours'), $this->order('2', '-1 hour')]);

        $this->poller()->run($this->connectionId);

        $this->assertSame(1, Order::query()->count());

        config()->set('channels.orders_per_hour', 100);
        $this->poller()->run($this->connectionId);

        $this->assertSame(['1', '2'], Order::query()->orderBy('external_id')->pluck('external_id')->all());
    }

    public function test_the_scheduler_queues_only_due_connections_of_enabled_tenants(): void
    {
        $this->assertSame(1, $this->app->make(OrderScheduler::class)->dispatchDue());
        Queue::assertPushed(PollOrders::class, 1);

        $this->shop([]);
        $this->poller()->run($this->connectionId);
        Queue::fake();

        $this->assertSame(0, $this->app->make(OrderScheduler::class)->dispatchDue());

        $this->travel(6)->minutes();
        $this->assertSame(1, $this->app->make(OrderScheduler::class)->dispatchDue());
    }

    public function test_a_rate_limited_shop_is_left_alone_until_the_retry_after_passes(): void
    {
        $connector = new FakeConnector(new StoreScenario(orders: [$this->order('1', '-1 hour')]));
        $connector->failure = ConnectorFailureReason::RateLimited;
        $connector->failureRetryAfter = 120;
        $this->app->make(ConnectorRegistry::class)->register('fake', $connector);

        $this->assertSame(0, $this->poller()->run($this->connectionId));
        $this->assertSame(0, $this->poller()->run($this->connectionId));

        $this->assertSame(1, $connector->calls('listOrdersModifiedSince'));
        $this->assertSame(0, $this->app->make(OrderScheduler::class)->dispatchDue());
        $this->assertEqualsWithDelta(120, now()->diffInSeconds(Connection::query()->findOrFail($this->connectionId)->throttled_until), 3);

        $connector->failure = null;
        $this->travel(121)->seconds();

        $this->assertSame(1, $this->poller()->run($this->connectionId));
    }

    public function test_no_poll_is_queued_when_the_flag_is_off(): void
    {
        $this->disableFeature('channels.orders');

        $this->assertSame(0, $this->app->make(OrderScheduler::class)->dispatchDue());
        Queue::assertNothingPushed();
    }

    /**
     * @param  list<RemoteOrder>  $orders
     */
    private function shop(array $orders): void
    {
        $this->app->make(ConnectorRegistry::class)->register('fake', new FakeConnector(new StoreScenario(orders: $orders)));
    }

    private function poller(): OrderPoller
    {
        return $this->app->make(OrderPoller::class);
    }

    private function order(string $id, string $modified): RemoteOrder
    {
        $at = CarbonImmutable::parse($modified, 'UTC');

        return new RemoteOrder(
            externalId: $id,
            number: '#'.$id,
            externalStatus: 'processing',
            currencyCode: 'HUF',
            netTotalMinor: 1000,
            taxTotalMinor: 270,
            grossTotalMinor: 1270,
            shippingGrossMinor: 0,
            discountGrossMinor: 0,
            pricesIncludeTax: true,
            placedAt: $at,
            modifiedAt: $at,
            lines: [new RemoteOrderLine('line-1', 'product', '10', 'SKU-10', 'Item', '1', 1000, 1270, 2700, 1000, 270, 1270)],
            buyer: [],
        );
    }
}
