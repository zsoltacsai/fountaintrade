<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Tests;

use Carbon\CarbonImmutable;
use FountainTrade\Catalog\Contracts\ProductType;
use FountainTrade\Catalog\Events\ProductArchived;
use FountainTrade\Channels\Contracts\ConnectionMode;
use FountainTrade\Channels\Contracts\ConnectionStatus;
use FountainTrade\Channels\Contracts\ConnectorFailureReason;
use FountainTrade\Channels\Contracts\InvalidChannelOperation;
use FountainTrade\Channels\Contracts\LinkStatus;
use FountainTrade\Channels\Contracts\RemoteProduct;
use FountainTrade\Channels\Contracts\Testing\StoreScenario;
use FountainTrade\Channels\Events\SyncItemFailed;
use FountainTrade\Channels\Jobs\DispatchOutbound;
use FountainTrade\Channels\Models\Connection;
use FountainTrade\Channels\Models\OutboundItem;
use FountainTrade\Channels\Models\ProductLink;
use FountainTrade\Channels\Services\ChannelsDataPurger;
use FountainTrade\Channels\Services\OpenOrderDeductions;
use FountainTrade\Channels\Services\OutboundControl;
use FountainTrade\Channels\Services\OutboundDispatcher;
use FountainTrade\Channels\Services\OutboundMarker;
use FountainTrade\Channels\Services\OutboundScheduler;
use FountainTrade\Channels\Tests\Concerns\InteractsWithCatalogProducts;
use FountainTrade\Channels\Tests\Concerns\InteractsWithChannelsTenants;
use FountainTrade\Channels\Tests\Concerns\InteractsWithConnections;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Inventory\Contracts\StockMovementReason;
use FountainTrade\Inventory\Events\StockChanged;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

final class OutboundStockTest extends TestCase
{
    use InteractsWithCatalogProducts;
    use InteractsWithChannelsTenants;
    use InteractsWithConnections;
    use RefreshDatabase;

    private int $tenantId;

    private int $connectionId;

    private int $locationId;

    /**
     * @var list<SyncItemFailed>
     */
    private array $failures = [];

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        $this->travelBack();
        parent::tearDown();
    }

    /**
     * @param  list<string>  $externalIds
     * @return array<int, int>
     */
    private function world(array $externalIds = ['101'], bool $live = true, ?StoreScenario $scenario = null): array
    {
        $products = array_map(static fn (string $id): RemoteProduct => new RemoteProduct($id, null, 'SKU-'.$id, 'Shop '.$id, true, '0'), $externalIds);
        $this->prepareConnections($scenario ?? new StoreScenario(products: $products));
        $this->enableFeature('channels.stock-sync');
        [$this->tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($this->tenantId);
        $this->actingAs($owner);
        Queue::fake();
        RateLimiter::clear('channels-outbound:1');

        $connection = $this->connectionIn(ConnectionStatus::Active);
        $connection->forceFill(['mode' => $live ? ConnectionMode::Live : ConnectionMode::Shadow])->save();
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

        Event::listen(SyncItemFailed::class, function (SyncItemFailed $event): void {
            $this->failures[] = $event;
        });

        $links = [];

        foreach ($externalIds as $externalId) {
            $productId = $this->catalogProduct($this->tenantId, 'SKU-'.$externalId);
            ProductLink::query()->create([
                'connection_id' => $this->connectionId,
                'product_id' => $productId,
                'external_id' => $externalId,
                'external_sku' => 'SKU-'.$externalId,
                'status' => LinkStatus::Linked,
                'matched_by' => 'sku',
            ]);
            $links[(int) $externalId] = $productId;
        }

        return $links;
    }

    private function setStock(int $productId, string $quantity): void
    {
        DB::table('inventory_stock_levels')->updateOrInsert(
            ['tenant_id' => $this->tenantId, 'location_id' => $this->locationId, 'product_id' => $productId],
            ['quantity' => $quantity, 'created_at' => now(), 'updated_at' => now()],
        );
    }

    private function changed(int $productId): void
    {
        event(new StockChanged($this->tenantId, $this->locationId, $productId, 1, '0', '1', '1', StockMovementReason::Receipt, null, now()->toImmutable()));
    }

    /**
     * @param  array<string, mixed>  $outbound
     */
    private function settings(array $outbound): void
    {
        $connection = Connection::query()->findOrFail($this->connectionId);
        $connection->forceFill(['settings' => ['outbound' => $outbound]])->save();
    }

    private function sync(): ?int
    {
        return $this->app->make(OutboundDispatcher::class)->run($this->connectionId);
    }

    private function item(int $productId): ?OutboundItem
    {
        $linkId = ProductLink::query()->where('product_id', $productId)->value('id');

        return OutboundItem::query()->where('link_id', $linkId)->first();
    }

    private function later(int $seconds): void
    {
        $this->travel($seconds)->seconds();
    }

    public function test_it_sends_stock_minus_open_orders_minus_the_reserve_in_one_call(): void
    {
        $links = $this->world();
        $this->settings(['reserve_mode' => 'fixed', 'reserve' => '2', 'delay' => 0]);
        $this->app->instance(OpenOrderDeductions::class, new class($links[101]) implements OpenOrderDeductions
        {
            public function __construct(private readonly int $productId) {}

            public function quantitiesFor(array $productIds): array
            {
                return [$this->productId => '3'];
            }
        });
        $this->setStock($links[101], '8');
        $this->changed($links[101]);

        $this->sync();

        $this->assertSame([['101=3']], $this->connector->pushedBatches);
        $this->assertSame(1, $this->connector->calls('pushStock'));
        $this->assertNull($this->item($links[101]));
        $this->assertSame(sha1('3'), ProductLink::query()->where('product_id', $links[101])->value('stock_synced_hash'));
    }

    public function test_many_changes_collapse_into_one_item_that_sends_the_latest_value(): void
    {
        $links = $this->world();
        $this->settings(['delay' => 30]);

        for ($i = 1; $i <= 20; $i++) {
            $this->setStock($links[101], (string) $i);
            $this->changed($links[101]);
        }

        $this->assertSame(1, OutboundItem::query()->count());
        Queue::assertPushed(DispatchOutbound::class);

        $this->sync();
        $this->assertSame(0, $this->connector->calls('pushStock'));

        $this->later(31);
        $this->sync();

        $this->assertSame([['101=20']], $this->connector->pushedBatches);
    }

    public function test_in_shadow_mode_nothing_is_sent_and_the_value_to_send_is_listed(): void
    {
        $links = $this->world(live: false);
        $this->settings(['delay' => 0]);
        $this->setStock($links[101], '7');
        $this->changed($links[101]);

        $this->sync();

        $this->assertSame(0, $this->connector->calls('pushStock'));
        $item = $this->item($links[101]);
        $this->assertSame(OutboundItem::SHADOW, $item?->status);
        $this->assertSame('7', $item->computed_quantity);

        $status = $this->app->make(OutboundControl::class)->status($this->connectionId, 1, 25);
        $this->assertSame(1, $status->deviationTotal);
        $this->assertSame('7', $status->deviations[0]->quantityToSend);
    }

    public function test_going_live_releases_the_shadow_items_and_the_next_run_sends_them(): void
    {
        $links = $this->world(live: false);
        $this->settings(['delay' => 0]);
        $this->setStock($links[101], '7');
        $this->changed($links[101]);
        $this->sync();

        $this->app->make(OutboundControl::class)->goLive($this->connectionId, 'verified_in_shadow');

        $this->assertSame(ConnectionMode::Live, Connection::query()->findOrFail($this->connectionId)->mode);
        $this->sync();
        $this->assertSame([['101=7']], $this->connector->pushedBatches);
    }

    public function test_going_live_needs_a_reason_the_manage_permission_and_a_location(): void
    {
        $this->world(live: false);
        $control = $this->app->make(OutboundControl::class);

        try {
            $control->goLive($this->connectionId, 'because');
            $this->fail('An unknown reason was accepted.');
        } catch (InvalidChannelOperation $exception) {
            $this->assertSame('invalid_reason', $exception->reason);
        }

        DB::table('channels_connection_locations')->delete();

        try {
            $control->goLive($this->connectionId, 'other');
            $this->fail('Going live without a location was accepted.');
        } catch (InvalidChannelOperation $exception) {
            $this->assertSame('locations_required', $exception->reason);
        }

        $manager = $this->addMember($this->tenantId, SystemRole::Manager);
        $this->actingAs($manager);
        $this->expectException(AuthorizationException::class);
        $control->goLive($this->connectionId, 'other');
    }

    public function test_a_store_rate_limit_pauses_the_connection_without_counting_an_attempt(): void
    {
        $links = $this->world();
        $this->settings(['delay' => 0]);
        $this->connector->failure = ConnectorFailureReason::RateLimited;
        $this->connector->failureRetryAfter = 60;
        $this->setStock($links[101], '5');
        $this->changed($links[101]);

        $this->sync();

        $connection = Connection::query()->findOrFail($this->connectionId);
        $this->assertNotNull($connection->throttled_until);
        $this->assertEqualsWithDelta(60, now()->diffInSeconds($connection->throttled_until, true), 3);
        $item = $this->item($links[101]);
        $this->assertSame(OutboundItem::DIRTY, $item?->status);
        $this->assertSame(0, $item->attempts);

        $this->connector->failure = null;
        $this->assertGreaterThan(0, $this->sync());
        $this->assertSame(1, $this->connector->calls('pushStock'));

        $this->later(61);
        $this->sync();
        $this->assertSame(2, $this->connector->calls('pushStock'));
        $this->assertNull($this->item($links[101]));
    }

    public function test_a_change_during_sending_is_not_lost(): void
    {
        $links = $this->world();
        $this->settings(['delay' => 30]);
        $this->setStock($links[101], '5');
        $this->changed($links[101]);
        OutboundItem::query()->update(['not_before' => now()]);
        $this->connector->onPushStock = function () use ($links): void {
            $this->setStock($links[101], '9');
            $this->app->make(OutboundMarker::class)->markStock($this->tenantId, $links[101], $this->locationId);
            $this->connector->onPushStock = null;
        };

        $this->sync();

        $item = $this->item($links[101]);
        $this->assertNotNull($item);
        $this->assertSame(OutboundItem::DIRTY, $item->status);

        $this->later(31);
        $this->sync();
        $this->assertSame(['101=5'], $this->connector->pushedBatches[0]);
        $this->assertSame(['101=9'], $this->connector->pushedBatches[1]);
        $this->assertNull($this->item($links[101]));
    }

    public function test_a_partly_successful_batch_closes_the_ok_items_and_handles_the_others_by_their_own_rule(): void
    {
        $links = $this->world(['101', '102', '103'], scenario: null);
        $this->settings(['delay' => 0]);
        $this->connector->rejectionCodes = ['102' => 'rejected_value', '103' => 'remote_missing'];

        foreach ($links as $productId) {
            $this->setStock($productId, '4');
            $this->changed($productId);
        }

        $this->sync();

        $this->assertNull($this->item($links[101]));
        $this->assertSame(OutboundItem::FAILED, $this->item($links[102])?->status);
        $this->assertSame('rejected_value', $this->item($links[102])->last_error_code);
        $this->assertSame(OutboundItem::FAILED, $this->item($links[103])?->status);
        $this->assertSame(LinkStatus::Broken, ProductLink::query()->where('product_id', $links[103])->first()?->status);
        $this->assertCount(2, $this->failures);
        $this->assertSame(1, $this->connector->calls('pushStock'));
    }

    public function test_a_store_product_without_stock_management_is_warned_about_and_skipped(): void
    {
        $links = $this->world();
        $this->settings(['delay' => 0]);
        $this->connector->rejectionCodes = ['101' => 'stock_not_managed'];
        $this->setStock($links[101], '4');
        $this->changed($links[101]);

        $this->sync();

        $this->assertSame('stock_not_managed', $this->item($links[101])?->last_error_code);
        $this->assertSame('stock_not_managed', ProductLink::query()->where('product_id', $links[101])->value('warning'));
        $this->assertNull(ProductLink::query()->where('product_id', $links[101])->value('stock_synced_hash'));
    }

    public function test_a_refused_key_marks_the_connection_and_keeps_the_items(): void
    {
        $links = $this->world();
        $this->settings(['delay' => 0]);
        $this->connector->failure = ConnectorFailureReason::Unauthorized;
        $this->setStock($links[101], '4');
        $this->changed($links[101]);

        $this->sync();

        $this->assertSame(ConnectionStatus::AuthFailed, Connection::query()->findOrFail($this->connectionId)->status);
        $item = $this->item($links[101]);
        $this->assertSame(OutboundItem::DIRTY, $item?->status);
        $this->assertSame(0, $item->attempts);
    }

    public function test_the_eighth_failed_attempt_moves_the_item_to_the_dead_letter_queue(): void
    {
        $links = $this->world();
        $this->settings(['delay' => 0]);
        $this->connector->failure = ConnectorFailureReason::Unavailable;
        $this->setStock($links[101], '4');
        $this->changed($links[101]);
        OutboundItem::query()->update(['attempts' => 7]);

        $this->sync();

        $this->assertSame(OutboundItem::FAILED, $this->item($links[101])?->status);
        $this->assertCount(1, $this->failures);
        $this->assertSame('unavailable', $this->failures[0]->errorCode);
    }

    public function test_five_failed_calls_degrade_the_connection_and_a_successful_probe_restores_it(): void
    {
        $links = $this->world();
        $this->settings(['delay' => 0]);
        $this->connector->failure = ConnectorFailureReason::Unavailable;
        $this->setStock($links[101], '4');
        $this->changed($links[101]);

        for ($i = 0; $i < 5; $i++) {
            $this->later(2 * 86_400);
            $this->sync();
        }

        $this->assertSame(ConnectionStatus::Degraded, Connection::query()->findOrFail($this->connectionId)->status);
        $calls = $this->connector->calls('pushStock');

        $this->later(86_400);
        $this->sync();
        $this->assertSame($calls, $this->connector->calls('pushStock'));
        $this->assertSame(ConnectionStatus::Degraded, Connection::query()->findOrFail($this->connectionId)->status);

        $this->connector->failure = null;
        $this->later(3_700);
        $this->sync();

        $this->assertSame(ConnectionStatus::Active, Connection::query()->findOrFail($this->connectionId)->status);
        $this->assertSame(0, Connection::query()->findOrFail($this->connectionId)->outbound_failures);
    }

    public function test_with_the_flag_off_the_engine_makes_no_call_and_the_marks_persist(): void
    {
        $links = $this->world();
        $this->settings(['delay' => 0]);
        $this->setStock($links[101], '4');
        $this->changed($links[101]);
        $this->disableFeature('channels.stock-sync');

        $this->assertNull($this->sync());

        $this->assertSame(0, $this->connector->calls('pushStock'));
        $this->assertSame(OutboundItem::DIRTY, $this->item($links[101])?->status);
    }

    public function test_the_job_state_holds_only_ids(): void
    {
        $this->world();
        $state = serialize(new DispatchOutbound($this->tenantId, $this->connectionId));

        $this->assertStringNotContainsString('canary', $state);
        $this->assertStringNotContainsString('credentials', $state);
        $this->assertSame($this->tenantId.':'.$this->connectionId, (new DispatchOutbound($this->tenantId, $this->connectionId))->uniqueId());
    }

    public function test_another_tenants_items_are_never_claimed(): void
    {
        $links = $this->world();
        $this->settings(['delay' => 0]);
        $this->setStock($links[101], '4');
        $this->changed($links[101]);

        $otherTenant = (int) DB::table('tenants')->insertGetId([
            'name' => 'Other', 'slug' => 'other-'.bin2hex(random_bytes(4)), 'country_code' => 'HU', 'currency_code' => 'HUF',
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $otherConnection = (int) DB::table('channels_connections')->insertGetId([
            'tenant_id' => $otherTenant, 'connector' => 'fake', 'name' => 'Other shop', 'status' => 'active', 'mode' => 'live',
            'base_url' => 'https://other.example.com', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $otherLink = (int) DB::table('channels_product_links')->insertGetId([
            'tenant_id' => $otherTenant, 'connection_id' => $otherConnection, 'product_id' => 999, 'external_id' => '101',
            'status' => 'linked', 'matched_by' => 'sku', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('channels_outbound_items')->insert([
            'tenant_id' => $otherTenant, 'connection_id' => $otherConnection, 'link_id' => $otherLink, 'kind' => 'stock',
            'status' => 'dirty', 'not_before' => now()->subMinute(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->sync();

        $this->assertSame('dirty', DB::table('channels_outbound_items')->where('tenant_id', $otherTenant)->value('status'));
        $this->assertSame(1, $this->connector->calls('pushStock'));
    }

    public function test_only_linked_links_of_connections_with_that_location_are_marked(): void
    {
        $links = $this->world(['101', '102']);
        $other = (int) DB::table('inventory_locations')->insertGetId([
            'tenant_id' => $this->tenantId, 'code' => 'OTHER', 'name' => 'Other', 'active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        ProductLink::query()->where('product_id', $links[102])->update(['status' => LinkStatus::Excluded->value]);

        event(new StockChanged($this->tenantId, $other, $links[101], 1, '0', '1', '1', StockMovementReason::Receipt, null, now()->toImmutable()));
        $this->assertSame(0, OutboundItem::query()->count());

        $this->changed($links[102]);
        $this->assertSame(0, OutboundItem::query()->count());

        $this->changed($links[101]);
        $this->assertSame(1, OutboundItem::query()->count());
    }

    public function test_the_quantity_never_goes_negative_and_percent_reserves_round_the_stock_down(): void
    {
        $links = $this->world();
        $this->settings(['reserve_mode' => 'percent', 'reserve' => '10', 'delay' => 0]);
        $this->setStock($links[101], '25.5');
        $this->changed($links[101]);
        $this->sync();
        $this->assertSame(['101=22'], $this->connector->pushedBatches[0]);

        $this->settings(['reserve_mode' => 'fixed', 'reserve' => '50', 'delay' => 0]);
        $this->changed($links[101]);
        $this->sync();
        $this->assertSame(['101=0'], $this->connector->pushedBatches[1]);
    }

    public function test_an_archived_product_sets_the_stock_in_the_store_to_zero(): void
    {
        $links = $this->world();
        $this->settings(['delay' => 0]);
        $this->setStock($links[101], '6');
        $this->changed($links[101]);
        $this->sync();

        $productId = $links[101];
        event(new ProductArchived($this->tenantId, $productId, 'SKU-101', 'Product', ProductType::RawMaterial, null, now()->toImmutable()));
        $this->sync();

        $this->assertSame(['101=0'], $this->connector->pushedBatches[1]);
    }

    public function test_the_settings_are_bounded_and_need_existing_locations(): void
    {
        $this->world();
        $control = $this->app->make(OutboundControl::class);
        $bad = [
            [[$this->locationId], 'fixed', '1000001', 30, 60],
            [[$this->locationId], 'percent', '101', 30, 60],
            [[$this->locationId], 'fixed', '-1', 30, 60],
            [[$this->locationId], 'fixed', '1', 601, 60],
            [[$this->locationId], 'fixed', '1', 30, 9],
            [[$this->locationId], 'fixed', '1', 30, 301],
            [[$this->locationId], 'other', '1', 30, 60],
        ];

        foreach ($bad as [$locations, $mode, $reserve, $delay, $rate]) {
            try {
                $control->configure($this->connectionId, $locations, $mode, $reserve, $delay, $rate);
                $this->fail('Out of range settings were accepted: '.$mode.' '.$reserve.' '.$delay.' '.$rate);
            } catch (InvalidChannelOperation $exception) {
                $this->assertSame('invalid_settings', $exception->reason);
            }
        }

        try {
            $control->configure($this->connectionId, [999_999], 'fixed', '1', 30, 60);
            $this->fail('A missing location was accepted.');
        } catch (InvalidChannelOperation $exception) {
            $this->assertSame('invalid_location', $exception->reason);
        }

        $saved = $control->configure($this->connectionId, [$this->locationId], 'percent', '12.5', 45, 120);
        $this->assertSame('percent', $saved->reserveMode);
        $this->assertSame(45, $saved->delaySeconds);
        $this->assertSame([$this->locationId], $saved->locationIds);
    }

    public function test_changing_the_settings_marks_the_linked_products_again(): void
    {
        $links = $this->world(['101', '102']);
        $this->app->make(OutboundControl::class)->configure($this->connectionId, [$this->locationId], 'fixed', '1', 0, 60);

        $this->assertSame(2, OutboundItem::query()->count());
        $this->assertSame(array_values($links), ProductLink::query()->whereIn('id', OutboundItem::query()->pluck('link_id'))->orderBy('id')->pluck('product_id')->all());
    }

    public function test_the_scheduler_queues_only_connections_with_due_items(): void
    {
        $links = $this->world();
        $this->settings(['delay' => 0]);
        $scheduler = $this->app->make(OutboundScheduler::class);

        $this->assertSame(0, $scheduler->dispatchDue());

        $this->setStock($links[101], '4');
        $this->changed($links[101]);
        Queue::fake();
        $this->assertSame(1, $scheduler->dispatchDue());
        Queue::assertPushed(DispatchOutbound::class, fn (DispatchOutbound $job): bool => $job->connectionId === $this->connectionId && $job->tenantId() === $this->tenantId);
    }

    public function test_the_purger_removes_the_outbound_items(): void
    {
        $links = $this->world();
        $this->changed($links[101]);
        $this->assertSame(1, OutboundItem::query()->count());

        $this->app->make(ChannelsDataPurger::class)->purge($this->tenantId);

        $this->assertSame(0, DB::table('channels_outbound_items')->count());
    }

    public function test_two_claims_never_take_the_same_item(): void
    {
        $links = $this->world(['101', '102']);
        $this->settings(['delay' => 0]);

        foreach ($links as $productId) {
            $this->setStock($productId, '4');
            $this->changed($productId);
        }

        $first = $this->app->make(OutboundDispatcher::class);
        $this->connector->onPushStock = function (): void {
            $this->connector->onPushStock = null;
            $this->assertNull($this->sync());
        };

        $first->run($this->connectionId);

        $this->assertSame(1, $this->connector->calls('pushStock'));
    }

    public function test_another_tenants_connection_is_not_found_for_every_entry_point(): void
    {
        $links = $this->world();
        $this->settings(['delay' => 0]);
        $this->setStock($links[101], '4');
        $this->changed($links[101]);

        $otherTenant = (int) DB::table('tenants')->insertGetId([
            'name' => 'Other', 'slug' => 'other-'.bin2hex(random_bytes(4)), 'country_code' => 'HU', 'currency_code' => 'HUF',
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $foreign = (int) DB::table('channels_connections')->insertGetId([
            'tenant_id' => $otherTenant, 'connector' => 'fake', 'name' => 'Foreign shop', 'status' => 'active', 'mode' => 'shadow',
            'base_url' => 'https://other.example.com', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $control = $this->app->make(OutboundControl::class);
        $calls = [
            fn () => $control->status($foreign, 1, 25),
            fn () => $control->configure($foreign, [$this->locationId], 'fixed', '1', 30, 60),
            fn () => $control->goLive($foreign, 'other'),
        ];

        foreach ($calls as $call) {
            try {
                $call();
                $this->fail('A foreign connection was reachable.');
            } catch (InvalidChannelOperation $exception) {
                $this->assertSame('connection_not_found', $exception->reason);
            }
        }

        $this->assertNull($this->app->make(OutboundDispatcher::class)->run($foreign));
        $this->assertSame(0, $this->connector->calls('pushStock'));
        $this->assertSame('shadow', DB::table('channels_connections')->where('id', $foreign)->value('mode'));
        $this->assertSame(0, DB::table('channels_connection_locations')->where('connection_id', $foreign)->count());
    }

    public function test_a_stock_item_pointing_at_another_tenants_link_is_failed_and_never_sent(): void
    {
        $this->world();
        $this->settings(['delay' => 0]);
        $otherTenant = (int) DB::table('tenants')->insertGetId([
            'name' => 'Other', 'slug' => 'other-'.bin2hex(random_bytes(4)), 'country_code' => 'HU', 'currency_code' => 'HUF',
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $otherConnection = (int) DB::table('channels_connections')->insertGetId([
            'tenant_id' => $otherTenant, 'connector' => 'fake', 'name' => 'Other shop', 'status' => 'active', 'mode' => 'live',
            'base_url' => 'https://other.example.com', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $foreignLink = (int) DB::table('channels_product_links')->insertGetId([
            'tenant_id' => $otherTenant, 'connection_id' => $otherConnection, 'product_id' => 999, 'external_id' => '555',
            'status' => 'linked', 'matched_by' => 'sku', 'created_at' => now(), 'updated_at' => now(),
        ]);
        OutboundItem::query()->delete();
        $itemId = (int) DB::table('channels_outbound_items')->insertGetId([
            'tenant_id' => $this->tenantId, 'connection_id' => $this->connectionId, 'link_id' => $foreignLink, 'kind' => 'stock',
            'status' => 'dirty', 'not_before' => now()->subMinute(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->sync();

        $this->assertSame(0, $this->connector->calls('pushStock'));
        $this->assertSame('failed', DB::table('channels_outbound_items')->where('id', $itemId)->value('status'));
        $this->assertSame('link_mismatch', DB::table('channels_outbound_items')->where('id', $itemId)->value('last_error_code'));
        $this->assertNull(DB::table('channels_product_links')->where('id', $foreignLink)->value('stock_synced_hash'));
    }
}
