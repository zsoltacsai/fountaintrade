<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Tests;

use Carbon\CarbonImmutable;
use FountainTrade\Channels\Contracts\ConnectionMode;
use FountainTrade\Channels\Contracts\ConnectionStatus;
use FountainTrade\Channels\Contracts\ConnectorRegistry;
use FountainTrade\Channels\Contracts\RemoteOrder;
use FountainTrade\Channels\Contracts\RemoteOrderLine;
use FountainTrade\Channels\Contracts\RemoteProduct;
use FountainTrade\Channels\Contracts\Testing\StoreScenario;
use FountainTrade\Channels\Models\Connection;
use FountainTrade\Channels\Models\Order;
use FountainTrade\Channels\Services\OrderPoller;
use FountainTrade\Channels\Services\OutboundDispatcher;
use FountainTrade\Channels\Tests\Concerns\InteractsWithChannelsTenants;
use FountainTrade\Channels\Tests\Concerns\InteractsWithConnections;
use FountainTrade\Inventory\Contracts\StockMovementReason;
use FountainTrade\Inventory\Events\StockChanged;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\StrayRequestException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use LogicException;
use Tests\TestCase;

final class ChannelsScaleTest extends TestCase
{
    use InteractsWithChannelsTenants;
    use InteractsWithConnections;
    use RefreshDatabase;

    private const array CAPS = ['PRODUCTS' => 50000, 'STORM_PRODUCTS' => 20000, 'STORM_ROUNDS' => 10, 'ORDERS' => 5000];

    private const array FULL = ['PRODUCTS' => 20000, 'STORM_PRODUCTS' => 3000, 'STORM_ROUNDS' => 3, 'ORDERS' => 1000];

    private const array SMALL = ['PRODUCTS' => 2000, 'STORM_PRODUCTS' => 300, 'STORM_ROUNDS' => 3, 'ORDERS' => 100];

    private const int TIME_BUDGET_SECONDS = 600;

    private int $tenantId;

    private int $connectionId;

    private int $locationId;

    private int $queries = 0;

    /**
     * @var list<int>
     */
    private array $productIds = [];

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    private function scale(string $name): int
    {
        $override = getenv('CHANNELS_SCALE_'.$name);

        if ($override !== false && $override !== '') {
            return max(1, min(self::CAPS[$name], (int) $override));
        }

        return getenv('CHANNELS_SCALE_PROFILE') === 'full' ? self::FULL[$name] : self::SMALL[$name];
    }

    private function products(): int
    {
        return $this->scale('PRODUCTS');
    }

    private function stormProducts(): int
    {
        return $this->scale('STORM_PRODUCTS');
    }

    private function stormRounds(): int
    {
        return $this->scale('STORM_ROUNDS');
    }

    private function orders(): int
    {
        return $this->scale('ORDERS');
    }

    private function guardSandbox(string $environment, Connection $connection): void
    {
        if ($environment !== 'testing') {
            throw new LogicException('The channels scale scenarios run only in the testing environment.');
        }

        $host = (string) parse_url((string) $connection->base_url, PHP_URL_HOST);

        if ($connection->connector !== 'fake' || ! str_ends_with($host, '.example.com')) {
            throw new LogicException('The channels scale scenarios accept only the fake connector and a reserved example host.');
        }

        if ($this->app->make(ConnectorRegistry::class)->get('fake') !== $this->connector) {
            throw new LogicException('The fake connector is not the registered one.');
        }
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_the_live_mode_scenarios_refuse_anything_but_the_fake_connector_in_the_testing_environment(): void
    {
        $this->prepareConnections();
        [$this->tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($this->tenantId);
        $this->actingAs($owner);
        $connection = $this->connectionIn(ConnectionStatus::Active);

        $this->guardSandbox('testing', $connection);
        $this->assertSame('testing', $this->app->environment());

        try {
            $this->guardSandbox('production', $connection);
            $this->fail('The guard accepted a production environment.');
        } catch (LogicException) {
        }

        $connection->forceFill(['connector' => 'woocommerce']);

        try {
            $this->guardSandbox('testing', $connection);
            $this->fail('The guard accepted a real connector.');
        } catch (LogicException) {
        }

        $connection->forceFill(['connector' => 'fake', 'base_url' => 'https://shop.real-store.hu']);

        try {
            $this->guardSandbox('testing', $connection);
            $this->fail('The guard accepted a real host.');
        } catch (LogicException) {
        }

        $this->expectException(StrayRequestException::class);
        Http::get('https://shop.real-store.hu/wp-json/wc/v3/products');
    }

    public function test_a_stock_change_storm_collapses_into_one_item_per_product_and_drains_in_full_batches(): void
    {
        $total = $this->products();
        $storm = min($this->stormProducts(), $total);
        $rounds = $this->stormRounds();
        $this->world($total);
        $this->listenForQueries();

        $started = microtime(true);
        $events = 0;

        for ($round = 1; $round <= $rounds; $round++) {
            for ($index = 1; $index <= $storm; $index++) {
                $productId = $this->productIdOf($index);
                $this->setStock($productId, (string) ($round * 10 + 1));
                $this->changed($productId);
                $events++;
            }
        }

        $markSeconds = microtime(true) - $started;
        $markQueries = $this->queries;

        $this->assertLessThan(self::TIME_BUDGET_SECONDS, $markSeconds);
        $this->assertSame($storm, DB::table('channels_outbound_items')->where('connection_id', $this->connectionId)->count());

        $this->queries = 0;
        $started = microtime(true);
        $runs = 0;
        $guard = 0;

        do {
            RateLimiter::clear('channels-outbound:'.$this->connectionId);
            $next = $this->app->make(OutboundDispatcher::class)->run($this->connectionId);
            $runs++;
            $guard++;
        } while ($next !== null && $guard < 200);

        $drainSeconds = microtime(true) - $started;
        $drainQueries = $this->queries;

        $batches = $this->connector->calls('pushStock');
        $batchSize = $this->connector->capabilities()->batchSize;

        $this->assertLessThan(self::TIME_BUDGET_SECONDS, $drainSeconds);
        $this->assertSame((int) ceil($storm / $batchSize), $batches);
        $this->assertSame(0, DB::table('channels_outbound_items')->where('connection_id', $this->connectionId)->count());

        $latest = (string) ($rounds * 10 + 1);
        $sent = [];

        foreach ($this->connector->pushedBatches as $batch) {
            foreach ($batch as $entry) {
                [$externalId, $quantity] = explode('=', $entry);
                $sent[$externalId] = $quantity;
            }
        }

        $this->assertCount($storm, $sent);
        $this->assertSame([$latest], array_values(array_unique($sent)));

        $this->report('stock-storm', [
            'products' => $total,
            'storm_products' => $storm,
            'events' => $events,
            'mark_seconds' => round($markSeconds, 2),
            'mark_queries' => $markQueries,
            'queries_per_event' => round($markQueries / max(1, $events), 2),
            'drain_runs' => $runs,
            'push_calls' => $batches,
            'drain_seconds' => round($drainSeconds, 2),
            'drain_queries' => $drainQueries,
            'peak_memory_mb' => round(memory_get_peak_usage(true) / 1048576, 1),
        ]);
    }

    public function test_a_thousand_orders_are_ingested_once_and_a_second_pass_changes_nothing(): void
    {
        $this->seed('FountainTrade\Core\Database\Seeders\CountryVatSeeder');
        $this->prepareConnections();
        $this->enableFeature('channels.orders');
        [$this->tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($this->tenantId);
        $this->actingAs($owner);
        Queue::fake();
        $this->connectionId = $this->connectionIn(ConnectionStatus::Active)->id;
        config()->set('channels.orders_per_hour', 1000000);

        $count = $this->orders();
        $base = CarbonImmutable::now('UTC')->subHours(3);
        $orders = [];

        for ($index = 1; $index <= $count; $index++) {
            $orders[] = $this->order((string) $index, $base->addSeconds($index));
        }

        $this->connector->useOrders($orders);
        $this->listenForQueries();

        $started = microtime(true);
        $runs = 0;

        do {
            $this->app->make(OrderPoller::class)->run($this->connectionId);
            $runs++;
        } while (Order::query()->count() < $count && $runs < 100);

        $seconds = microtime(true) - $started;
        $queries = $this->queries;

        $this->assertLessThan(self::TIME_BUDGET_SECONDS, $seconds);
        $this->assertSame($count, Order::query()->count());
        $this->assertSame($count, Order::query()->distinct()->count('external_id'));
        $this->assertSame(0, Order::query()->where('version', '!=', 1)->count());

        $this->queries = 0;
        $this->app->make(OrderPoller::class)->run($this->connectionId);

        $this->assertSame($count, Order::query()->count());
        $this->assertSame(0, Order::query()->where('version', '!=', 1)->count());

        $this->report('orders', [
            'orders' => $count,
            'poll_runs' => $runs,
            'seconds' => round($seconds, 2),
            'queries' => $queries,
            'queries_per_order' => round($queries / max(1, $count), 2),
            'second_pass_queries' => $this->queries,
            'peak_memory_mb' => round(memory_get_peak_usage(true) / 1048576, 1),
        ]);
    }

    private function world(int $total): void
    {
        $products = [];

        for ($index = 1; $index <= $total; $index++) {
            $products[] = new RemoteProduct((string) $index, null, 'SKU-'.$index, 'Shop '.$index, true, '0');
        }

        $this->prepareConnections(new StoreScenario(products: $products));
        $this->enableFeature('channels.stock-sync');
        [$this->tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($this->tenantId);
        $this->actingAs($owner);
        Queue::fake();

        $connection = $this->connectionIn(ConnectionStatus::Active);
        $this->guardSandbox($this->app->environment(), $connection);
        $connection->forceFill([
            'mode' => ConnectionMode::Live,
            'settings' => ['outbound' => ['delay' => 0, 'rate_limit' => 300]],
        ])->save();
        $this->connectionId = $connection->id;

        $this->locationId = (int) DB::table('inventory_locations')->insertGetId([
            'tenant_id' => $this->tenantId,
            'code' => 'MAIN',
            'name' => 'Main',
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('channels_connection_locations')->insert([
            'tenant_id' => $this->tenantId,
            'connection_id' => $this->connectionId,
            'location_id' => $this->locationId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $now = now();

        foreach (array_chunk(range(1, $total), 1000) as $chunk) {
            DB::table('catalog_products')->insert(array_map(fn (int $index): array => [
                'tenant_id' => $this->tenantId,
                'sku' => 'SKU-'.$index,
                'name' => 'Product '.$index,
                'type' => 'raw_material',
                'active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ], $chunk));
        }

        $ids = array_values(array_map(static fn (mixed $id): int => (int) $id, DB::table('catalog_products')->where('tenant_id', $this->tenantId)->orderBy('id')->pluck('id')->all()));

        foreach (array_chunk($ids, 1000, true) as $chunk) {
            DB::table('channels_product_links')->insert(array_map(fn (int $productId, int $position): array => [
                'tenant_id' => $this->tenantId,
                'connection_id' => $this->connectionId,
                'product_id' => $productId,
                'external_id' => (string) ($position + 1),
                'external_sku' => 'SKU-'.($position + 1),
                'status' => 'linked',
                'matched_by' => 'sku',
                'created_at' => $now,
                'updated_at' => $now,
            ], $chunk, array_keys($chunk)));

            DB::table('inventory_stock_levels')->insert(array_map(fn (int $productId): array => [
                'tenant_id' => $this->tenantId,
                'location_id' => $this->locationId,
                'product_id' => $productId,
                'quantity' => '10',
                'created_at' => $now,
                'updated_at' => $now,
            ], $chunk));
        }

        $this->productIds = $ids;
    }

    private function productIdOf(int $index): int
    {
        return $this->productIds[$index - 1];
    }

    private function setStock(int $productId, string $quantity): void
    {
        DB::table('inventory_stock_levels')
            ->where('tenant_id', $this->tenantId)
            ->where('location_id', $this->locationId)
            ->where('product_id', $productId)
            ->update(['quantity' => $quantity, 'updated_at' => now()]);
    }

    private function changed(int $productId): void
    {
        event(new StockChanged($this->tenantId, $this->locationId, $productId, 1, '0', '1', '1', StockMovementReason::Receipt, null, now()->toImmutable()));
    }

    private function listenForQueries(): void
    {
        $this->queries = 0;
        DB::listen(function (): void {
            $this->queries++;
        });
    }

    /**
     * @param  array<string, int|float>  $figures
     */
    private function report(string $scenario, array $figures): void
    {
        $line = 'CHANNELS-SCALE '.$scenario.' '.json_encode($figures, JSON_THROW_ON_ERROR);
        fwrite(STDERR, PHP_EOL.$line.PHP_EOL);
    }

    private function order(string $id, CarbonImmutable $at): RemoteOrder
    {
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
