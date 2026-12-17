<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Tests;

use Carbon\CarbonImmutable;
use FountainTrade\Channels\Contracts\ConnectionStatus;
use FountainTrade\Channels\Contracts\InvalidChannelOperation;
use FountainTrade\Channels\Contracts\LinkStatus;
use FountainTrade\Channels\Events\ProductLinksChanged;
use FountainTrade\Channels\Models\Connection;
use FountainTrade\Channels\Models\OutboundItem;
use FountainTrade\Channels\Models\ProductLink;
use FountainTrade\Channels\Models\SyncRun;
use FountainTrade\Channels\Services\ChannelsPruner;
use FountainTrade\Channels\Services\ConnectionAlerts;
use FountainTrade\Channels\Services\SyncFailures;
use FountainTrade\Channels\Services\SyncMonitor;
use FountainTrade\Channels\Tests\Concerns\InteractsWithCatalogProducts;
use FountainTrade\Channels\Tests\Concerns\InteractsWithChannelsTenants;
use FountainTrade\Channels\Tests\Concerns\InteractsWithConnections;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Entitlements\PlanSlug;
use FountainTrade\Core\Contracts\Notifications\NotificationCenter;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery;
use RuntimeException;
use Tests\TestCase;

final class SyncMonitorTest extends TestCase
{
    use InteractsWithCatalogProducts;
    use InteractsWithChannelsTenants;
    use InteractsWithConnections;
    use RefreshDatabase;

    private int $tenantId;

    private int $connectionId;

    /**
     * @var list<int>
     */
    private array $linkIds = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepareConnections();
        [$this->tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($this->tenantId);
        $this->actingAs($owner);
        Queue::fake();
        $this->connectionId = $this->connectionIn(ConnectionStatus::Active)->id;

        foreach (['A', 'B', 'C'] as $sku) {
            $link = ProductLink::query()->create([
                'connection_id' => $this->connectionId,
                'product_id' => $this->catalogProduct($this->tenantId, 'SKU-'.$sku),
                'external_id' => 'ext-'.$sku,
                'external_sku' => 'SKU-'.$sku,
                'status' => LinkStatus::Linked,
                'matched_by' => 'sku',
            ]);
            $this->linkIds[] = $link->id;
        }
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_the_overview_matches_the_tables(): void
    {
        $this->item($this->linkIds[0], 'stock', OutboundItem::DIRTY, dirtyAt: now()->subMinutes(10));
        $this->item($this->linkIds[1], 'stock', OutboundItem::FAILED, error: 'store_rejected', attempts: 3);
        $this->item($this->linkIds[2], 'price', OutboundItem::FAILED, error: 'invalid_price');
        $this->item($this->linkIds[0], 'price', OutboundItem::SHADOW);
        DB::table('channels_product_links')->where('id', $this->linkIds[0])->update(['stock_synced_at' => '2026-12-01 10:00:00']);
        DB::table('channels_sync_runs')->insert(['tenant_id' => $this->tenantId, 'connection_id' => $this->connectionId, 'stream' => 'link', 'trigger' => 'manual', 'status' => 'closed', 'items_total' => 5, 'items_ok' => 4, 'items_failed' => 1, 'created_at' => now(), 'updated_at' => now()]);

        $overview = $this->app->make(SyncMonitor::class)->overview($this->connectionId);

        $this->assertSame(1, $overview['groups']['stock']['pending']);
        $this->assertSame(1, $overview['groups']['stock']['failed']);
        $this->assertSame(1, $overview['groups']['price']['failed']);
        $this->assertSame(1, $overview['groups']['price']['shadow']);
        $this->assertEqualsWithDelta(600, $overview['groups']['stock']['oldest_pending_age_seconds'], 5);
        $this->assertStringStartsWith('2026-12-01T10:00:00', (string) $overview['groups']['stock']['last_success_at']);
        $this->assertSame(['linked' => 3], $overview['links']);
        $this->assertCount(1, $overview['runs']);
        $this->assertSame(1, $overview['runs'][0]['items_failed']);
        $this->assertSame('active', $overview['connection']['status']);
    }

    public function test_the_failure_list_has_codes_but_no_store_text(): void
    {
        $this->item($this->linkIds[1], 'stock', OutboundItem::FAILED, error: 'store_rejected', attempts: 3);
        $this->item($this->linkIds[0], 'stock', OutboundItem::DIRTY);

        $page = $this->app->make(SyncMonitor::class)->failures($this->connectionId, 1, 1000);

        $this->assertSame(1, $page['total']);
        $this->assertSame(100, $page['per_page']);
        $this->assertSame('store_rejected', $page['items'][0]['error_code']);
        $this->assertSame(3, $page['items'][0]['attempts']);
        $this->assertSame('SKU-B', $page['items'][0]['sku']);
    }

    public function test_a_failed_item_can_be_retried_and_the_retry_is_audited(): void
    {
        $failed = $this->item($this->linkIds[1], 'stock', OutboundItem::FAILED, error: 'store_rejected', attempts: 3);
        Event::fake([ProductLinksChanged::class]);

        $this->assertSame(1, $this->app->make(SyncFailures::class)->retry($this->connectionId, $failed));

        $item = OutboundItem::query()->findOrFail($failed);
        $this->assertSame(OutboundItem::DIRTY, $item->status);
        $this->assertSame(0, $item->attempts);
        $this->assertNull($item->last_error_code);
        Event::assertDispatched(ProductLinksChanged::class, static fn (ProductLinksChanged $event): bool => $event->action === 'retried' && $event->count === 1);
        $this->assertReason('item_not_found', fn () => $this->app->make(SyncFailures::class)->retry($this->connectionId, $failed));
    }

    public function test_retry_all_requeues_every_failed_item_of_the_connection_only(): void
    {
        $this->item($this->linkIds[0], 'stock', OutboundItem::FAILED, error: 'a');
        $this->item($this->linkIds[1], 'stock', OutboundItem::FAILED, error: 'b');
        $this->item($this->linkIds[2], 'stock', OutboundItem::DIRTY);
        $second = $this->connectionIn(ConnectionStatus::Active, 'Second')->id;
        $foreignLink = ProductLink::query()->create(['connection_id' => $second, 'product_id' => $this->catalogProduct($this->tenantId, 'SKU-Z'), 'external_id' => 'z', 'external_sku' => 'SKU-Z', 'status' => LinkStatus::Linked, 'matched_by' => 'sku']);
        DB::table('channels_outbound_items')->insert(['tenant_id' => $this->tenantId, 'connection_id' => $second, 'link_id' => $foreignLink->id, 'kind' => 'stock', 'status' => 'failed', 'attempts' => 2, 'created_at' => now(), 'updated_at' => now()]);

        $this->assertSame(2, $this->app->make(SyncFailures::class)->retryAll($this->connectionId));

        $this->assertSame(1, DB::table('channels_outbound_items')->where('status', 'failed')->count());
        $this->assertSame(2, (int) DB::table('channels_outbound_items')->where('connection_id', $second)->value('attempts'));
    }

    public function test_a_failed_item_can_be_excluded_from_the_link(): void
    {
        $failed = $this->item($this->linkIds[1], 'stock', OutboundItem::FAILED, error: 'store_rejected');

        $this->app->make(SyncFailures::class)->exclude($this->connectionId, $failed);

        $this->assertSame(LinkStatus::Excluded, ProductLink::query()->findOrFail($this->linkIds[1])->status);
        $this->assertSame(0, OutboundItem::query()->where('status', 'failed')->count());
    }

    public function test_an_item_or_connection_of_another_tenant_is_not_reachable(): void
    {
        $failed = $this->item($this->linkIds[1], 'stock', OutboundItem::FAILED, error: 'x');
        [$other, $owner] = $this->tenantWithMember();
        $this->actAsTenant($other);
        $this->actingAs($owner);

        $this->assertReason('connection_not_found', fn () => $this->app->make(SyncMonitor::class)->overview($this->connectionId));
        $this->assertReason('connection_not_found', fn () => $this->app->make(SyncMonitor::class)->failures($this->connectionId));
        $this->assertReason('connection_not_found', fn () => $this->app->make(SyncFailures::class)->retry($this->connectionId, $failed));
        $this->assertReason('connection_not_found', fn () => $this->app->make(SyncFailures::class)->retryAll($this->connectionId));
        $this->assertReason('connection_not_found', fn () => $this->app->make(SyncFailures::class)->exclude($this->connectionId, $failed));
        $this->assertSame('failed', DB::table('channels_outbound_items')->where('id', $failed)->value('status'));
    }

    public function test_an_item_of_another_connection_is_not_found_through_this_one(): void
    {
        $second = $this->connectionIn(ConnectionStatus::Active, 'Second')->id;
        $failed = $this->item($this->linkIds[1], 'stock', OutboundItem::FAILED, error: 'x');

        $this->assertReason('item_not_found', fn () => $this->app->make(SyncFailures::class)->retry($second, $failed));
        $this->assertReason('item_not_found', fn () => $this->app->make(SyncFailures::class)->exclude($second, $failed));
    }

    public function test_the_roles_and_the_plan_are_enforced(): void
    {
        $failed = $this->item($this->linkIds[1], 'stock', OutboundItem::FAILED, error: 'x');

        foreach ([SystemRole::Cashier, SystemRole::Accountant] as $role) {
            $this->actingAs($this->addMember($this->tenantId, $role));

            foreach ([
                fn () => $this->app->make(SyncMonitor::class)->overview($this->connectionId),
                fn () => $this->app->make(SyncFailures::class)->retry($this->connectionId, $failed),
                fn () => $this->app->make(SyncFailures::class)->retryAll($this->connectionId),
            ] as $call) {
                try {
                    $call();
                    $this->fail('A '.$role->value.' reached the sync monitor.');
                } catch (AuthorizationException) {
                    $this->addToAssertionCount(1);
                }
            }
        }

        $this->assertSame('failed', DB::table('channels_outbound_items')->where('id', $failed)->value('status'));

        [$start, $owner] = $this->tenantWithMember(SystemRole::Owner, PlanSlug::Start);
        $this->actAsTenant($start);
        $this->actingAs($owner);
        $this->assertReason('module_not_entitled', fn () => $this->app->make(SyncMonitor::class)->overview($this->connectionId));
    }

    public function test_the_http_monitor_answers_and_hides_other_tenants(): void
    {
        $this->item($this->linkIds[1], 'stock', OutboundItem::FAILED, error: 'x');

        $this->getJson(route('channels.sync.show', $this->connectionId))->assertOk()->assertJsonPath('data.groups.stock.failed', 1);
        $this->getJson(route('channels.sync.failures', $this->connectionId))->assertOk()->assertJsonPath('total', 1);
        $this->postJson(route('channels.sync.retry-all', $this->connectionId))->assertOk()->assertJsonPath('retried', 1);

        [$other, $owner] = $this->tenantWithMember();
        $this->actAsTenant($other);
        $this->actingAs($owner);

        $this->getJson(route('channels.sync.show', $this->connectionId))->assertNotFound();
        $this->postJson(route('channels.sync.retry-all', $this->connectionId))->assertNotFound();
    }

    public function test_the_monitor_page_renders_for_the_browser_and_the_actions_redirect_back(): void
    {
        $failed = $this->item($this->linkIds[1], 'stock', OutboundItem::FAILED, error: 'store_rejected', attempts: 2);
        $headers = $this->inertiaHeaders();

        $this->get(route('channels.sync.show', $this->connectionId))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('channels/sync/Show')
                ->where('can_manage', true)
                ->where('reconcile_halted', false)
                ->where('failures.total', 1)
                ->where('overview.groups.stock.failed', 1)
                ->where('overview.unlinked_products.count', 0));

        $this->post(route('channels.sync.retry', [$this->connectionId, $failed]), [], $headers)->assertRedirect();
        $this->assertSame('dirty', DB::table('channels_outbound_items')->where('id', $failed)->value('status'));

        $this->post(route('channels.sync.reconcile', $this->connectionId), [], $headers)->assertRedirect();
        $this->post(route('channels.sync.retry-all', $this->connectionId), [], $headers)->assertRedirect();
    }

    public function test_the_page_and_the_actions_do_not_cross_tenants_connections_or_roles(): void
    {
        $failed = $this->item($this->linkIds[1], 'stock', OutboundItem::FAILED, error: 'x');
        $second = $this->connectionIn(ConnectionStatus::Active, 'Second')->id;
        $headers = $this->inertiaHeaders();

        $this->get(route('channels.sync.show', $second))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('failures.total', 0)
                ->where('failures.items', [])
                ->where('overview.groups.stock.failed', 0));

        $this->post(route('channels.sync.retry', [$second, $failed]), [], $headers)->assertNotFound();
        $this->post(route('channels.sync.exclude', [$second, $failed]), [], $headers)->assertNotFound();
        $this->assertSame('failed', DB::table('channels_outbound_items')->where('id', $failed)->value('status'));

        $this->actingAs($this->addMember($this->tenantId, SystemRole::Cashier));

        $this->get(route('channels.sync.show', $this->connectionId))->assertForbidden();
        $this->post(route('channels.sync.retry', [$this->connectionId, $failed]), [], $headers)->assertForbidden();
        $this->post(route('channels.sync.exclude', [$this->connectionId, $failed]), [], $headers)->assertForbidden();
        $this->post(route('channels.sync.retry-all', $this->connectionId), [], $headers)->assertForbidden();
        $this->post(route('channels.sync.reconcile', $this->connectionId), [], $headers)->assertForbidden();

        [$other, $owner] = $this->tenantWithMember();
        $this->actAsTenant($other);
        $this->actingAs($owner);

        $this->get(route('channels.sync.show', $this->connectionId))->assertNotFound();
        $this->post(route('channels.sync.retry', [$this->connectionId, $failed]), [], $headers)->assertNotFound();
        $this->post(route('channels.sync.exclude', [$this->connectionId, $failed]), [], $headers)->assertNotFound();
        $this->post(route('channels.sync.retry-all', $this->connectionId), [], $headers)->assertNotFound();
        $this->post(route('channels.sync.reconcile', $this->connectionId), [], $headers)->assertNotFound();
        $this->assertSame('failed', DB::table('channels_outbound_items')->where('id', $failed)->value('status'));
    }

    public function test_alerts_go_out_once_per_interval_for_the_states_that_need_attention(): void
    {
        $connection = Connection::query()->findOrFail($this->connectionId);
        $connection->forceFill(['status' => ConnectionStatus::AuthFailed])->save();
        $degraded = $this->connectionIn(ConnectionStatus::Degraded, 'Slow');
        $degraded->forceFill(['degraded_since' => now()->subHours(25)])->save();
        $recent = $this->connectionIn(ConnectionStatus::Degraded, 'Recent');
        $recent->forceFill(['degraded_since' => now()->subHours(2)])->save();
        $this->connectionIn(ConnectionStatus::Active, 'Healthy');
        $this->item($this->linkIds[1], 'stock', OutboundItem::FAILED, error: 'x');
        $alerts = $this->app->make(ConnectionAlerts::class);

        $this->assertSame(3, $alerts->send());
        $this->assertSame(0, $alerts->send());

        $this->travel(61)->minutes();
        $this->assertSame(3, $alerts->send());
    }

    public function test_the_failure_queue_of_another_tenant_cannot_be_seen_or_handled_through_an_own_connection(): void
    {
        $failed = $this->item($this->linkIds[1], 'stock', OutboundItem::FAILED, error: 'x');
        [$other, $owner] = $this->tenantWithMember();
        $this->actAsTenant($other);
        $this->actingAs($owner);
        $ownConnection = $this->connectionIn(ConnectionStatus::Active, 'Other store')->id;

        $this->assertSame(0, $this->app->make(SyncMonitor::class)->failures($ownConnection)['total']);
        $this->assertReason('item_not_found', fn () => $this->app->make(SyncFailures::class)->retry($ownConnection, $failed));
        $this->assertReason('item_not_found', fn () => $this->app->make(SyncFailures::class)->exclude($ownConnection, $failed));
        $this->assertSame(0, $this->app->make(SyncFailures::class)->retryAll($ownConnection));
        $this->assertSame('failed', DB::table('channels_outbound_items')->where('id', $failed)->value('status'));
        $this->assertSame(LinkStatus::Linked, ProductLink::query()->withoutGlobalScopes()->findOrFail($this->linkIds[1])->status);
    }

    public function test_an_alert_of_one_tenant_reaches_only_its_own_owners(): void
    {
        $this->connectionIn(ConnectionStatus::Active, 'Healthy');
        [$other, $otherOwner] = $this->tenantWithMember();
        $this->actAsTenant($other);
        $this->connectionIn(ConnectionStatus::AuthFailed, 'Broken');
        $this->actAsTenant($this->tenantId);

        $this->assertSame(1, $this->app->make(ConnectionAlerts::class)->send());

        $rows = DB::table('core_notifications')->get();
        $this->assertCount(1, $rows);
        $this->assertSame($other, (int) $rows[0]->tenant_id);
        $this->assertSame($otherOwner->id, (int) $rows[0]->notifiable_id);
    }

    public function test_a_failed_delivery_does_not_use_up_the_interval(): void
    {
        Connection::query()->findOrFail($this->connectionId)->forceFill(['status' => ConnectionStatus::AuthFailed])->save();
        $real = $this->app->make(NotificationCenter::class);
        $failing = Mockery::mock(NotificationCenter::class);
        $failing->shouldReceive('send')->andThrow(new RuntimeException('down'));
        $this->app->instance(NotificationCenter::class, $failing);

        $this->assertSame(0, $this->app->make(ConnectionAlerts::class)->send());
        $this->assertSame(0, DB::table('core_notifications')->count());

        $this->app->instance(NotificationCenter::class, $real);

        $this->assertSame(1, $this->app->make(ConnectionAlerts::class)->send());
        $this->assertSame(1, DB::table('core_notifications')->count());
        $this->assertSame(0, $this->app->make(ConnectionAlerts::class)->send());
    }

    public function test_the_pruner_removes_only_what_is_past_the_retention_and_supports_a_dry_run(): void
    {
        $old = now()->subDays(100);
        $this->syncRun('closed', $old);
        $this->syncRun('running', $old);
        $this->syncRun('closed', now()->subDays(10));
        DB::table('channels_inbound_events')->insert([
            ['tenant_id' => $this->tenantId, 'connection_id' => $this->connectionId, 'source' => 'webhook', 'delivery_id' => 'old', 'topic' => 'order.updated', 'resource_type' => 'order', 'external_id' => '1', 'body_hash' => str_repeat('a', 64), 'status' => 'ignored', 'received_at' => now()->subDays(40), 'created_at' => now(), 'updated_at' => now()],
            ['tenant_id' => $this->tenantId, 'connection_id' => $this->connectionId, 'source' => 'webhook', 'delivery_id' => 'new', 'topic' => 'order.updated', 'resource_type' => 'order', 'external_id' => '2', 'body_hash' => str_repeat('b', 64), 'status' => 'ignored', 'received_at' => now()->subDays(1), 'created_at' => now(), 'updated_at' => now()],
        ]);
        $pruner = $this->app->make(ChannelsPruner::class);

        $this->assertSame(['inbound_events' => 1, 'sync_runs' => 1], $pruner->prune(true));
        $this->assertSame(3, SyncRun::query()->count());
        $this->assertSame(2, DB::table('channels_inbound_events')->count());

        $this->assertSame(['inbound_events' => 1, 'sync_runs' => 1], $pruner->prune());
        $this->assertSame(2, SyncRun::query()->count());
        $this->assertSame(1, DB::table('channels_inbound_events')->count());
        $this->assertSame(1, SyncRun::query()->where('status', 'running')->count());
    }

    public function test_an_unprocessed_inbound_event_is_never_deleted_however_old(): void
    {
        $this->inboundEvent('open', 'received', now()->subDays(400));
        $this->inboundEvent('done', 'processed', now()->subDays(400));
        $this->inboundEvent('bad', 'failed', now()->subDays(400));
        $pruner = $this->app->make(ChannelsPruner::class);

        $this->assertSame(2, $pruner->prune(true)['inbound_events']);
        $this->assertSame(2, $pruner->prune()['inbound_events']);

        $this->assertSame(['open'], DB::table('channels_inbound_events')->pluck('delivery_id')->all());
    }

    public function test_the_pruner_works_per_tenant_and_leaves_the_rows_of_other_tenants(): void
    {
        $this->inboundEvent('mine', 'processed', now()->subDays(40));
        $this->syncRun('closed', now()->subDays(100));
        [$other] = $this->tenantWithMember(plan: PlanSlug::Start);
        $this->actAsTenant($other);
        $otherConnection = $this->connectionIn(ConnectionStatus::Active, 'Other')->id;
        $this->actAsTenant($this->tenantId);
        DB::table('channels_inbound_events')->insert($this->inboundRow($other, $otherConnection, 'theirs', 'processed', now()->subDays(40)));
        DB::table('channels_sync_runs')->insert(['tenant_id' => $other, 'connection_id' => $otherConnection, 'stream' => 'link', 'trigger' => 'manual', 'status' => 'closed', 'created_at' => now()->subDays(100), 'updated_at' => now()->subDays(100)]);
        $pruner = $this->app->make(ChannelsPruner::class);

        $this->assertSame(['inbound_events' => 1, 'sync_runs' => 1], $pruner->pruneTenant($this->tenantId));
        $this->assertSame(['theirs'], DB::table('channels_inbound_events')->pluck('delivery_id')->all());
        $this->assertSame(1, DB::table('channels_sync_runs')->where('tenant_id', $other)->count());

        $this->assertSame(['inbound_events' => 1, 'sync_runs' => 1], $pruner->prune());
        $this->assertSame(0, DB::table('channels_inbound_events')->count());
    }

    /**
     * @return array<string, string>
     */
    private function inertiaHeaders(): array
    {
        $version = $this->get(route('channels.sync.show', $this->connectionId))->viewData('page')['version'];

        return ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) $version];
    }

    private function inboundEvent(string $delivery, string $status, mixed $receivedAt): void
    {
        DB::table('channels_inbound_events')->insert($this->inboundRow($this->tenantId, $this->connectionId, $delivery, $status, $receivedAt));
    }

    /**
     * @return array<string, mixed>
     */
    private function inboundRow(int $tenantId, int $connectionId, string $delivery, string $status, mixed $receivedAt): array
    {
        return ['tenant_id' => $tenantId, 'connection_id' => $connectionId, 'source' => 'webhook', 'delivery_id' => $delivery, 'topic' => 'order.updated', 'resource_type' => 'order', 'external_id' => $delivery, 'body_hash' => hash('sha256', $delivery), 'status' => $status, 'received_at' => $receivedAt, 'created_at' => now(), 'updated_at' => now()];
    }

    private function syncRun(string $status, mixed $updatedAt): void
    {
        DB::table('channels_sync_runs')->insert(['tenant_id' => $this->tenantId, 'connection_id' => $this->connectionId, 'stream' => 'link', 'trigger' => 'manual', 'status' => $status, 'created_at' => $updatedAt, 'updated_at' => $updatedAt]);
    }

    private function item(int $linkId, string $kind, string $status, ?string $error = null, int $attempts = 0, mixed $dirtyAt = null): int
    {
        return (int) DB::table('channels_outbound_items')->insertGetId([
            'tenant_id' => $this->tenantId,
            'connection_id' => $this->connectionId,
            'link_id' => $linkId,
            'kind' => $kind,
            'status' => $status,
            'dirty_at' => $dirtyAt ?? now(),
            'attempts' => $attempts,
            'last_error_code' => $error,
            'last_attempt_at' => $error === null ? null : now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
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
