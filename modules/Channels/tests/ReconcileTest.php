<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Tests;

use FountainTrade\Channels\Contracts\ConnectionAccess;
use FountainTrade\Channels\Contracts\ConnectionMode;
use FountainTrade\Channels\Contracts\ConnectionStatus;
use FountainTrade\Channels\Contracts\ConnectorFailureReason;
use FountainTrade\Channels\Contracts\InvalidChannelOperation;
use FountainTrade\Channels\Contracts\LinkStatus;
use FountainTrade\Channels\Contracts\OutboundTarget;
use FountainTrade\Channels\Contracts\RemoteProduct;
use FountainTrade\Channels\Contracts\Testing\StoreScenario;
use FountainTrade\Channels\Events\ProductLinksChanged;
use FountainTrade\Channels\Jobs\ReconcileConnection;
use FountainTrade\Channels\Models\Connection;
use FountainTrade\Channels\Models\OutboundItem;
use FountainTrade\Channels\Models\ProductLink;
use FountainTrade\Channels\Models\SyncRun;
use FountainTrade\Channels\Services\Reconciler;
use FountainTrade\Channels\Services\ReconcileScheduler;
use FountainTrade\Channels\Services\SyncMonitor;
use FountainTrade\Channels\Services\Webhooks;
use FountainTrade\Channels\Tests\Concerns\InteractsWithCatalogProducts;
use FountainTrade\Channels\Tests\Concerns\InteractsWithChannelsTenants;
use FountainTrade\Channels\Tests\Concerns\InteractsWithConnections;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Entitlements\PlanSlug;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

final class ReconcileTest extends TestCase
{
    use InteractsWithCatalogProducts;
    use InteractsWithChannelsTenants;
    use InteractsWithConnections;
    use RefreshDatabase;

    private int $tenantId;

    private int $connectionId;

    private int $locationId;

    /**
     * @var array<int, int>
     */
    private array $links = [];

    protected function tearDown(): void
    {
        $this->travelBack();
        parent::tearDown();
    }

    /**
     * @param  array<int, array{stock?: string, price?: int, sku?: string}>  $remote
     * @param  list<string>  $absent
     */
    private function world(array $remote = [], array $absent = [], bool $live = true, int $count = 10, bool $priceSync = false): void
    {
        $products = [];

        for ($id = 101; $id < 101 + $count; $id++) {
            $key = (string) $id;

            if (in_array($key, $absent, true)) {
                continue;
            }

            $products[] = new RemoteProduct($key, null, $remote[$id]['sku'] ?? 'SKU-'.$key, 'Shop '.$key, true, $remote[$id]['stock'] ?? '0', $remote[$id]['price'] ?? 1300);
        }

        $this->prepareConnections(new StoreScenario(products: $products));
        $this->enableFeature('channels.stock-sync');
        $this->enableFeature('channels.price-sync');
        $this->enableFeature('channels.orders');
        [$this->tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($this->tenantId);
        $this->actingAs($owner);
        Queue::fake();
        RateLimiter::clear('channels-outbound:1');

        $connection = $this->connectionIn(ConnectionStatus::Active);
        $connection->forceFill([
            'mode' => $live ? ConnectionMode::Live : ConnectionMode::Shadow,
            'prices_include_tax' => true,
            'store_currency' => 'HUF',
            'settings' => ['outbound' => ['delay' => 0, 'price_sync' => $priceSync]],
        ])->save();
        $this->connectionId = $connection->id;

        $this->locationId = (int) DB::table('inventory_locations')->insertGetId(['tenant_id' => $this->tenantId, 'code' => 'MAIN', 'name' => 'Main', 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('channels_connection_locations')->insert(['tenant_id' => $this->tenantId, 'connection_id' => $this->connectionId, 'location_id' => $this->locationId, 'created_at' => now(), 'updated_at' => now()]);

        for ($id = 101; $id < 101 + $count; $id++) {
            $productId = $this->catalogProduct($this->tenantId, 'SKU-'.$id);
            DB::table('catalog_products')->where('id', $productId)->update(['sale_price_gross' => 1300, 'sale_price_net' => 1024, 'price_currency' => 'HUF']);
            $link = ProductLink::query()->create([
                'connection_id' => $this->connectionId,
                'product_id' => $productId,
                'external_id' => (string) $id,
                'external_sku' => 'SKU-'.$id,
                'status' => LinkStatus::Linked,
                'matched_by' => 'sku',
            ]);
            $link->forceFill(['stock_synced_hash' => sha1('0'), 'price_synced_hash' => sha1('1300|HUF|gross')])->save();
            $this->links[$id] = $link->id;
        }
    }

    private function reconcile(bool $force = false): SyncRun
    {
        $run = $this->app->make(Reconciler::class)->run($this->connectionId, 'manual', $force);
        $this->assertInstanceOf(SyncRun::class, $run);

        return $run;
    }

    private function link(int $externalId): ProductLink
    {
        return ProductLink::query()->findOrFail($this->links[$externalId]);
    }

    public function test_a_stock_changed_by_hand_in_the_store_is_corrected_and_logged(): void
    {
        $this->world([103 => ['stock' => '9']]);
        Event::fake([ProductLinksChanged::class]);

        $run = $this->reconcile();

        $this->assertSame(SyncRun::CLOSED, $run->status);
        $this->assertSame(1, $run->summary['stock_drift']);
        $this->assertSame(1, $run->summary['drift']);
        $this->assertSame(10, $run->items_total);
        $this->assertNull($this->link(103)->stock_synced_hash);
        $this->assertSame(sha1('0'), $this->link(104)->stock_synced_hash);
        $items = OutboundItem::query()->where('kind', 'stock')->get();
        $this->assertCount(1, $items);
        $this->assertSame($this->links[103], $items[0]->link_id);
        $this->assertSame(OutboundItem::DIRTY, $items[0]->status);
        Event::assertDispatched(ProductLinksChanged::class, static fn (ProductLinksChanged $event): bool => $event->action === 'drift_corrected' && $event->count === 1);
    }

    public function test_a_second_run_changes_nothing_when_there_is_no_drift(): void
    {
        $this->world();

        $run = $this->reconcile();

        $this->assertSame(0, $run->summary['drift']);
        $this->assertSame(0, OutboundItem::query()->count());
        $this->assertSame(sha1('0'), $this->link(101)->stock_synced_hash);
    }

    public function test_fields_owned_by_the_store_are_left_alone(): void
    {
        $this->world([102 => ['stock' => '9', 'price' => 777]], live: false);

        $run = $this->reconcile();

        $this->assertSame(0, $run->summary['drift']);
        $this->assertSame(sha1('0'), $this->link(102)->stock_synced_hash);
        $this->assertSame(sha1('1300|HUF|gross'), $this->link(102)->price_synced_hash);
    }

    public function test_a_price_changed_in_the_store_is_left_alone_when_the_price_sync_is_off(): void
    {
        $this->world([105 => ['price' => 777]], priceSync: false);

        $run = $this->reconcile();

        $this->assertSame(0, $run->summary['price_drift']);
        $this->assertSame(sha1('1300|HUF|gross'), $this->link(105)->price_synced_hash);
        $this->assertSame(0, OutboundItem::query()->where('kind', 'price')->count());
    }

    public function test_a_price_changed_by_hand_is_corrected_when_the_price_belongs_to_vendolum(): void
    {
        $this->world([105 => ['price' => 777]], priceSync: true);

        $run = $this->reconcile();

        $this->assertSame(1, $run->summary['price_drift']);
        $this->assertNull($this->link(105)->price_synced_hash);
        $this->assertSame(sha1('1300|HUF|gross'), $this->link(106)->price_synced_hash);
        $this->assertSame([$this->links[105]], OutboundItem::query()->where('kind', 'price')->pluck('link_id')->all());
    }

    public function test_a_link_whose_store_product_disappeared_becomes_broken_and_recovers(): void
    {
        $this->world(absent: ['104']);

        $run = $this->reconcile();

        $this->assertSame(1, $run->summary['missing']);
        $this->assertSame(LinkStatus::Broken, $this->link(104)->status);
        $this->assertSame('remote_missing', $this->link(104)->warning);
        $this->assertSame(LinkStatus::Linked, $this->link(105)->status);

        $this->connector->useProducts([...$this->connector->storedProducts(), new RemoteProduct('104', null, 'SKU-104', 'Shop 104', true, '0')]);

        $again = $this->reconcile();

        $this->assertSame(1, $again->summary['restored']);
        $this->assertSame(LinkStatus::Linked, $this->link(104)->status);
        $this->assertNull($this->link(104)->warning);
    }

    public function test_a_changed_sku_of_the_store_is_taken_over(): void
    {
        $this->world([107 => ['sku' => 'NEW-107']]);

        $run = $this->reconcile();

        $this->assertSame(1, $run->summary['sku_changed']);
        $this->assertSame('NEW-107', $this->link(107)->external_sku);
    }

    public function test_a_drift_above_the_limit_stops_the_run_and_asks_for_confirmation(): void
    {
        $this->world([101 => ['stock' => '5'], 102 => ['stock' => '6'], 103 => ['stock' => '7']]);

        $run = $this->reconcile();

        $this->assertSame(SyncRun::READY, $run->status);
        $this->assertSame(1, $run->summary['halted']);
        $this->assertSame(3, $run->summary['drift']);
        $this->assertSame(sha1('0'), $this->link(101)->stock_synced_hash);
        $this->assertSame(0, OutboundItem::query()->count());
        $this->assertSame(1, DB::table('core_notifications')->count());
        $this->assertTrue($this->app->make(Reconciler::class)->halted($this->connectionId));
    }

    public function test_the_confirmation_applies_the_halted_run(): void
    {
        $this->world([101 => ['stock' => '5'], 102 => ['stock' => '6'], 103 => ['stock' => '7']]);
        $this->reconcile();

        $this->app->make(Reconciler::class)->request($this->connectionId, true);

        Queue::assertPushed(ReconcileConnection::class, fn (ReconcileConnection $job): bool => $job->force && $job->connectionId === $this->connectionId && $job->targetTenantId === $this->tenantId);

        $run = $this->reconcile(true);

        $this->assertSame(SyncRun::CLOSED, $run->status);
        $this->assertNull($this->link(101)->stock_synced_hash);
        $this->assertSame(3, OutboundItem::query()->where('kind', 'stock')->count());
        $this->assertFalse($this->app->make(Reconciler::class)->halted($this->connectionId));
    }

    public function test_a_confirmation_needs_a_halted_run(): void
    {
        $this->world();
        $this->reconcile();

        $this->assertReason('reconcile_not_halted', fn () => $this->app->make(Reconciler::class)->request($this->connectionId, true));
        Queue::assertNothingPushed();
    }

    public function test_a_disabled_webhook_of_the_store_is_repaired(): void
    {
        $this->world();
        $webhooks = $this->app->make(Webhooks::class);
        $webhooks->enable($this->connectionId);
        $this->assertCount(1, $this->connector->registrations);

        $healthy = $this->reconcile();
        $this->assertSame(1, $healthy->summary['webhooks_ok']);
        $this->assertCount(1, $this->connector->registrations);

        $this->connector->deactivateWebhook('w2');

        $repaired = $this->reconcile();

        $this->assertSame(1, $repaired->summary['webhooks_repaired']);
        $this->assertCount(2, $this->connector->registrations);
        $this->assertCount(3, array_filter($this->connector->registeredWebhooks(), static fn ($hook): bool => $hook->active));

        $this->assertSame(1, $this->reconcile()->summary['webhooks_ok']);
    }

    public function test_a_missing_webhook_of_the_store_is_repaired(): void
    {
        $this->world();
        $this->app->make(Webhooks::class)->enable($this->connectionId);
        $this->connector->removeWebhooks($this->access(), ['w1']);

        $this->assertSame(1, $this->reconcile()->summary['webhooks_repaired']);
        $this->assertCount(2, $this->connector->registrations);
    }

    public function test_a_connection_without_webhooks_is_not_touched(): void
    {
        $this->world();

        $summary = $this->reconcile()->summary;

        $this->assertArrayNotHasKey('webhooks_ok', $summary);
        $this->assertSame(0, $this->connector->calls('listWebhooks'));
    }

    public function test_a_store_failure_ends_the_run_without_changes(): void
    {
        $this->world([101 => ['stock' => '5']]);
        $this->connector->failure = ConnectorFailureReason::Unavailable;

        $run = $this->reconcile();

        $this->assertSame(SyncRun::FAILED, $run->status);
        $this->assertSame('unavailable', $run->error_code);
        $this->assertSame(sha1('0'), $this->link(101)->stock_synced_hash);
    }

    public function test_only_one_run_is_active_per_connection(): void
    {
        $this->world();
        SyncRun::query()->create(['connection_id' => $this->connectionId, 'stream' => 'reconcile', 'trigger' => 'schedule', 'status' => SyncRun::RUNNING, 'started_at' => now()->subMinutes(5)]);

        $this->assertNull($this->app->make(Reconciler::class)->run($this->connectionId, 'schedule'));
        $this->assertSame(1, SyncRun::query()->count());

        $this->travel(61)->minutes();

        $this->assertInstanceOf(SyncRun::class, $this->app->make(Reconciler::class)->run($this->connectionId, 'schedule'));
        $this->assertSame('abandoned', SyncRun::query()->orderBy('id')->firstOrFail()->error_code);
    }

    public function test_a_paused_connection_is_not_reconciled(): void
    {
        $this->world();
        Connection::query()->whereKey($this->connectionId)->update(['status' => ConnectionStatus::Paused->value]);

        $this->assertNull($this->app->make(Reconciler::class)->run($this->connectionId, 'schedule'));
        $this->assertSame(0, $this->connector->calls('listProducts'));
    }

    public function test_the_service_enforces_the_tenant_the_flag_the_plan_and_the_role(): void
    {
        $this->world([101 => ['stock' => '5']]);
        [$other, $otherOwner] = $this->tenantWithMember();
        $this->actAsTenant($other);
        $this->actingAs($otherOwner);

        $this->assertReason('connection_not_found', fn () => $this->app->make(Reconciler::class)->run($this->connectionId, 'manual'));
        $this->assertReason('connection_not_found', fn () => $this->app->make(Reconciler::class)->request($this->connectionId, false));
        $this->assertSame(0, SyncRun::query()->withoutGlobalScopes()->count());

        [$start, $startOwner] = $this->tenantWithMember(SystemRole::Owner, PlanSlug::Start);
        $this->actAsTenant($start);
        $this->actingAs($startOwner);
        $this->assertReason('module_not_entitled', fn () => $this->app->make(Reconciler::class)->run($this->connectionId, 'manual'));
        $this->assertReason('module_not_entitled', fn () => $this->app->make(Reconciler::class)->request($this->connectionId, false));

        $this->actAsTenant($this->tenantId);
        $this->assertSame(sha1('0'), $this->link(101)->stock_synced_hash);
        $this->actingAs($this->addMember($this->tenantId, SystemRole::Cashier));

        try {
            $this->app->make(Reconciler::class)->request($this->connectionId, false);
            $this->fail('A cashier requested a reconcile.');
        } catch (AuthorizationException) {
            $this->addToAssertionCount(1);
        }

        Queue::assertNothingPushed();
    }

    public function test_a_remaining_webhook_with_a_lost_identifier_is_replaced_not_duplicated(): void
    {
        $this->world();
        $this->app->make(Webhooks::class)->enable($this->connectionId);
        $this->connector->registerWebhooks($this->access(), 'https://other.example/api/channels/v1/hooks/foreign-key', 'foreign-secret');
        $connection = Connection::query()->findOrFail($this->connectionId);
        $connection->forceFill(['settings' => [...($connection->settings ?? []), 'webhooks' => ['ids' => [], 'stale_ids' => [], 'registered_at' => now()->toIso8601String(), 'rotated_at' => null, 'warning' => null]]])->save();

        $run = $this->reconcile();

        $this->assertSame(1, $run->summary['webhooks_repaired']);
        $ours = array_values(array_filter($this->connector->registeredWebhooks(), static fn ($hook): bool => str_contains((string) $hook->deliveryUrl, '/api/channels/v1/hooks/') && ! str_contains((string) $hook->deliveryUrl, 'foreign-key')));
        $this->assertCount(3, $ours);
        $this->assertSame(['w7', 'w8', 'w9'], array_map(static fn ($hook): string => $hook->externalId, $ours));
        $this->assertCount(3, array_filter($this->connector->registeredWebhooks(), static fn ($hook): bool => str_contains((string) $hook->deliveryUrl, 'foreign-key')));
    }

    public function test_a_webhook_without_a_delivery_url_is_not_healthy(): void
    {
        $this->world();
        $this->app->make(Webhooks::class)->enable($this->connectionId);
        $this->connector->hideWebhookUrl('w1');

        $this->assertSame(1, $this->reconcile()->summary['webhooks_repaired']);
    }

    public function test_a_rate_limited_store_postpones_the_reconcile_by_its_retry_after(): void
    {
        $this->world();
        $this->connector->failure = ConnectorFailureReason::RateLimited;
        $this->connector->failureRetryAfter = 120;

        $run = $this->reconcile();

        $this->assertSame(SyncRun::FAILED, $run->status);
        $this->assertSame('rate_limited', $run->error_code);
        $until = Connection::query()->findOrFail($this->connectionId)->throttled_until;
        $this->assertNotNull($until);
        $this->assertEqualsWithDelta(120, now()->diffInSeconds($until, false), 5);

        $this->connector->failure = null;
        $calls = $this->connector->calls('listProducts');

        $this->assertNull($this->app->make(Reconciler::class)->run($this->connectionId, 'schedule'));
        $this->assertSame($calls, $this->connector->calls('listProducts'));
        $this->assertFalse($this->app->make(ReconcileScheduler::class)->isDue(Connection::query()->findOrFail($this->connectionId)));

        $this->travel(121)->seconds();
        $this->assertInstanceOf(SyncRun::class, $this->app->make(Reconciler::class)->run($this->connectionId, 'schedule'));
    }

    public function test_the_retry_after_is_kept_between_thirty_seconds_and_an_hour(): void
    {
        $this->world();
        $this->connector->failure = ConnectorFailureReason::RateLimited;

        foreach ([[5, 30], [99999, 3600]] as [$retryAfter, $expected]) {
            Connection::query()->whereKey($this->connectionId)->update(['throttled_until' => null]);
            $this->connector->failureRetryAfter = $retryAfter;
            $this->reconcile();

            $until = Connection::query()->findOrFail($this->connectionId)->throttled_until;
            $this->assertNotNull($until);
            $this->assertEqualsWithDelta($expected, now()->diffInSeconds($until, false), 5);
        }
    }

    public function test_the_run_and_the_repair_need_the_permission_of_a_logged_in_user_but_not_of_the_system(): void
    {
        $this->world();
        $this->app->make(Webhooks::class)->enable($this->connectionId);
        $this->actingAs($this->addMember($this->tenantId, SystemRole::Cashier));

        foreach ([
            fn () => $this->app->make(Reconciler::class)->run($this->connectionId, 'manual'),
            fn () => $this->app->make(Webhooks::class)->repair($this->connectionId),
        ] as $call) {
            try {
                $call();
                $this->fail('A cashier reached a reconcile entry point.');
            } catch (AuthorizationException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame(0, SyncRun::query()->count());
        $this->assertCount(1, $this->connector->registrations);

        Auth::forgetGuards();

        $this->assertInstanceOf(SyncRun::class, $this->app->make(Reconciler::class)->run($this->connectionId, 'schedule'));
        $this->assertTrue($this->app->make(Webhooks::class)->repair($this->connectionId));
    }

    public function test_the_entry_points_check_the_flag_and_the_plan(): void
    {
        $this->world();
        $this->app->make(Webhooks::class)->enable($this->connectionId);
        Auth::forgetGuards();

        $this->disableFeature('channels.connections');
        $this->assertReason('feature_disabled', fn () => $this->app->make(Reconciler::class)->run($this->connectionId, 'schedule'));
        $this->enableFeature('channels.connections');

        $this->disableFeature('channels.orders');
        $this->assertReason('feature_disabled', fn () => $this->app->make(Webhooks::class)->repair($this->connectionId));
        $this->enableFeature('channels.orders');

        [$start] = $this->tenantWithMember(SystemRole::Owner, PlanSlug::Start);
        $this->actAsTenant($start);
        $this->assertReason('module_not_entitled', fn () => $this->app->make(Reconciler::class)->run($this->connectionId, 'schedule'));
        $this->assertReason('module_not_entitled', fn () => $this->app->make(Webhooks::class)->repair($this->connectionId));
    }

    public function test_a_connection_of_another_tenant_cannot_be_reached_by_the_system_entry_points(): void
    {
        $this->world();
        $this->app->make(Webhooks::class)->enable($this->connectionId);
        Auth::forgetGuards();
        [$other] = $this->tenantWithMember();
        $this->actAsTenant($other);

        $this->assertReason('connection_not_found', fn () => $this->app->make(Reconciler::class)->run($this->connectionId, 'schedule'));
        $this->assertFalse($this->app->make(Webhooks::class)->repair($this->connectionId));
        $this->assertCount(1, $this->connector->registrations);
    }

    public function test_the_http_request_queues_the_run_and_hides_other_tenants(): void
    {
        $this->world();

        $this->postJson(route('channels.sync.reconcile', $this->connectionId))->assertStatus(202)->assertJsonPath('queued', true);
        $this->postJson(route('channels.sync.reconcile', $this->connectionId), ['confirm' => true])->assertStatus(422);
        Queue::assertPushed(ReconcileConnection::class, 1);

        [$other, $owner] = $this->tenantWithMember();
        $this->actAsTenant($other);
        $this->actingAs($owner);

        $this->postJson(route('channels.sync.reconcile', $this->connectionId))->assertNotFound();
    }

    public function test_the_scheduler_queues_the_due_connections_only(): void
    {
        $this->world();
        $scheduler = $this->app->make(ReconcileScheduler::class);

        $this->assertSame(1, $scheduler->dispatchDue());
        Queue::assertPushed(ReconcileConnection::class, fn (ReconcileConnection $job): bool => $job->targetTenantId === $this->tenantId && $job->connectionId === $this->connectionId && ! $job->force);

        $run = SyncRun::query()->create(['connection_id' => $this->connectionId, 'stream' => 'reconcile', 'trigger' => 'schedule', 'status' => SyncRun::CLOSED, 'started_at' => now()->subHours(2)]);
        $this->assertSame(0, $scheduler->dispatchDue());

        $run->forceFill(['started_at' => now()->subHours(25)])->save();
        $this->assertSame(1, $scheduler->dispatchDue());

        $run->forceFill(['status' => SyncRun::READY, 'summary' => ['halted' => 1], 'started_at' => now()->subDays(3)])->save();
        $this->assertSame(0, $scheduler->dispatchDue());

        $run->forceFill(['started_at' => now()->subDays(8)])->save();
        $this->assertSame(1, $scheduler->dispatchDue());

        $this->disableFeature('channels.connections');
        $this->assertSame(0, $scheduler->dispatchDue());
    }

    public function test_the_command_queues_the_due_connections(): void
    {
        $this->world();

        $this->assertSame(0, Artisan::call('ft:channels:reconcile'));

        Queue::assertPushed(ReconcileConnection::class, 1);
    }

    public function test_the_command_queues_one_connection_even_with_force(): void
    {
        $this->world();

        $this->assertSame(0, Artisan::call('ft:channels:reconcile', ['--connection' => (string) $this->connectionId, '--force' => true]));
        Queue::assertPushed(ReconcileConnection::class, fn (ReconcileConnection $job): bool => $job->force && $job->connectionId === $this->connectionId);

        $this->assertSame(1, Artisan::call('ft:channels:reconcile', ['--connection' => '999999']));
    }

    public function test_the_monitor_counts_the_products_that_are_not_linked_yet(): void
    {
        $this->world(count: 3);
        $this->catalogProduct($this->tenantId, 'FREE-1');
        $this->catalogProduct($this->tenantId, 'FREE-2');
        $this->catalogProduct($this->tenantId, 'GONE', archived: true);
        [$other] = $this->tenantWithMember();
        $this->catalogProduct($other, 'FOREIGN');
        $excluded = $this->catalogProduct($this->tenantId, 'EXCLUDED');
        ProductLink::query()->create(['connection_id' => $this->connectionId, 'product_id' => $excluded, 'external_id' => null, 'external_sku' => null, 'status' => LinkStatus::Excluded, 'matched_by' => 'manual']);

        $overview = $this->app->make(SyncMonitor::class)->overview($this->connectionId);

        $this->assertSame(['count' => 2, 'capped' => false], $overview['unlinked_products']);
    }

    private function access(): ConnectionAccess
    {
        return new ConnectionAccess(new OutboundTarget('https://shop.example.com', 'shop.example.com', '93.184.216.34'), $this->credentials());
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
}
