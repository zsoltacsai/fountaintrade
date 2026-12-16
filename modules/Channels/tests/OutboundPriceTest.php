<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Tests;

use Carbon\CarbonImmutable;
use FountainTrade\Catalog\Events\ProductPriceChanged;
use FountainTrade\Channels\Contracts\ConnectionMode;
use FountainTrade\Channels\Contracts\ConnectionStatus;
use FountainTrade\Channels\Contracts\InvalidChannelOperation;
use FountainTrade\Channels\Contracts\LinkStatus;
use FountainTrade\Channels\Contracts\RemoteProduct;
use FountainTrade\Channels\Contracts\Testing\StoreScenario;
use FountainTrade\Channels\Events\SyncItemFailed;
use FountainTrade\Channels\Models\Connection;
use FountainTrade\Channels\Models\OutboundItem;
use FountainTrade\Channels\Models\ProductLink;
use FountainTrade\Channels\Services\OutboundControl;
use FountainTrade\Channels\Services\OutboundDispatcher;
use FountainTrade\Channels\Services\OutboundSettingsData;
use FountainTrade\Channels\Tests\Concerns\InteractsWithCatalogProducts;
use FountainTrade\Channels\Tests\Concerns\InteractsWithChannelsTenants;
use FountainTrade\Channels\Tests\Concerns\InteractsWithConnections;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

final class OutboundPriceTest extends TestCase
{
    use InteractsWithCatalogProducts;
    use InteractsWithChannelsTenants;
    use InteractsWithConnections;
    use RefreshDatabase;

    private int $tenantId;

    private int $connectionId;

    private int $productId;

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

    private function world(bool $live = true, ?bool $includesTax = true, string $storeCurrency = 'HUF', bool $priceSync = true, string $priceSource = 'vendolum'): void
    {
        $this->prepareConnections(new StoreScenario(products: [new RemoteProduct('101', null, 'SKU-101', 'Shop 101', true, '0')]));
        $this->enableFeature('channels.stock-sync');
        $this->enableFeature('channels.price-sync');
        [$this->tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($this->tenantId);
        $this->actingAs($owner);
        Queue::fake();
        RateLimiter::clear('channels-outbound:1');

        $connection = $this->connectionIn(ConnectionStatus::Active);
        $connection->forceFill([
            'mode' => $live ? ConnectionMode::Live : ConnectionMode::Shadow,
            'prices_include_tax' => $includesTax,
            'store_currency' => $storeCurrency,
            'settings' => ['outbound' => ['delay' => 0, 'price_sync' => $priceSync, 'price_source' => $priceSource]],
        ])->save();
        $this->connectionId = $connection->id;

        $this->productId = $this->catalogProduct($this->tenantId, 'SKU-101');
        $this->setPrice(1300, 1024);
        ProductLink::query()->create([
            'connection_id' => $this->connectionId,
            'product_id' => $this->productId,
            'external_id' => '101',
            'external_sku' => 'SKU-101',
            'status' => LinkStatus::Linked,
            'matched_by' => 'sku',
        ]);

        Event::listen(SyncItemFailed::class, function (SyncItemFailed $event): void {
            $this->failures[] = $event;
        });
    }

    private function setPrice(?int $gross, ?int $net, string $currency = 'HUF'): void
    {
        DB::table('catalog_products')->where('id', $this->productId)->update([
            'sale_price_gross' => $gross,
            'sale_price_net' => $net,
            'price_currency' => $currency,
        ]);
    }

    private function changed(): void
    {
        event(new ProductPriceChanged($this->tenantId, $this->productId, 'SKU-101', null, now()->toImmutable()));
    }

    private function sync(): ?int
    {
        return $this->app->make(OutboundDispatcher::class)->run($this->connectionId);
    }

    private function item(): ?OutboundItem
    {
        return OutboundItem::query()->where('kind', 'price')->first();
    }

    public function test_a_store_with_prices_including_tax_gets_the_gross_price(): void
    {
        $this->world(includesTax: true);
        $this->changed();
        $this->sync();

        $this->assertSame(1, $this->connector->calls('pushPrices'));
        $this->assertSame(1300, $this->connector->storedProducts()[0]->priceMinor);
        $this->assertNull($this->item());
        $this->assertNotNull(ProductLink::query()->first()?->price_synced_hash);
        $this->assertNull(ProductLink::query()->first()->stock_synced_hash);
    }

    public function test_a_store_with_prices_excluding_tax_gets_the_net_price(): void
    {
        $this->world(includesTax: false);
        $this->changed();
        $this->sync();

        $this->assertSame(1024, $this->connector->storedProducts()[0]->priceMinor);
    }

    public function test_an_unchanged_price_is_not_sent_again(): void
    {
        $this->world();
        $this->changed();
        $this->sync();
        $this->changed();
        $this->sync();

        $this->assertSame(1, $this->connector->calls('pushPrices'));
        $this->assertNull($this->item());
    }

    public function test_a_product_without_a_price_is_rejected_and_nothing_is_sent(): void
    {
        $this->world();
        $this->setPrice(null, null);
        $this->changed();
        $this->sync();

        $this->assertSame(0, $this->connector->calls('pushPrices'));
        $this->assertSame(OutboundItem::FAILED, $this->item()?->status);
        $this->assertSame('price_missing', $this->item()->last_error_code);
        $this->assertCount(1, $this->failures);
    }

    public function test_a_connection_whose_tax_setting_is_unknown_sends_no_price(): void
    {
        $this->world(includesTax: null);
        $this->changed();
        $this->sync();

        $this->assertSame(0, $this->connector->calls('pushPrices'));
        $this->assertSame('price_basis_unknown', $this->item()?->last_error_code);
    }

    public function test_a_price_in_another_currency_than_the_store_is_not_sent(): void
    {
        $this->world(storeCurrency: 'EUR');
        $this->changed();
        $this->sync();

        $this->assertSame(0, $this->connector->calls('pushPrices'));
        $this->assertSame('currency_mismatch', $this->item()?->last_error_code);
    }

    public function test_a_store_owned_price_creates_no_price_item(): void
    {
        $this->world(priceSource: 'store');
        $this->changed();

        $this->assertSame(0, OutboundItem::query()->where('kind', 'price')->count());
    }

    public function test_with_price_sync_off_for_the_connection_nothing_is_marked(): void
    {
        $this->world(priceSync: false);
        $this->changed();

        $this->assertSame(0, OutboundItem::query()->count());
    }

    public function test_in_shadow_mode_the_price_is_listed_and_not_sent(): void
    {
        $this->world(live: false);
        $this->changed();
        $this->sync();

        $this->assertSame(0, $this->connector->calls('pushPrices'));
        $this->assertSame(OutboundItem::SHADOW, $this->item()?->status);
        $this->assertSame('1300 HUF', $this->item()->computed_quantity);

        $status = $this->app->make(OutboundControl::class)->status($this->connectionId, 1, 25);
        $this->assertSame('price', $status->deviations[0]->kind);
    }

    public function test_with_the_price_flag_off_no_price_call_is_made_and_the_mark_persists(): void
    {
        $this->world();
        $this->changed();
        $this->disableFeature('channels.price-sync');
        $this->sync();

        $this->assertSame(0, $this->connector->calls('pushPrices'));
        $this->assertSame(OutboundItem::DIRTY, $this->item()?->status);
    }

    public function test_a_missing_store_product_breaks_the_link(): void
    {
        $this->world();
        $this->connector->rejectionCodes = ['101' => 'remote_missing'];
        $this->changed();
        $this->sync();

        $this->assertSame(LinkStatus::Broken, ProductLink::query()->first()?->status);
        $this->assertSame(OutboundItem::FAILED, $this->item()?->status);
    }

    public function test_price_sync_cannot_be_enabled_on_a_connection_in_another_currency(): void
    {
        $this->world(storeCurrency: 'EUR', priceSync: false);
        $locationId = (int) DB::table('inventory_locations')->insertGetId([
            'tenant_id' => $this->tenantId, 'code' => 'MAIN', 'name' => 'Main', 'active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);

        try {
            $this->app->make(OutboundControl::class)->configure($this->connectionId, [$locationId], 'fixed', '0', 30, 60, true, 'vendolum');
            $this->fail('Price sync was enabled on a mismatching currency.');
        } catch (InvalidChannelOperation $exception) {
            $this->assertSame('currency_mismatch', $exception->reason);
        }

        $saved = $this->app->make(OutboundControl::class)->configure($this->connectionId, [$locationId], 'fixed', '0', 30, 60, false, 'vendolum');
        $this->assertFalse($saved->priceSync);
    }

    public function test_enabling_price_sync_marks_the_linked_products_and_disabling_removes_the_price_items(): void
    {
        $this->world(priceSync: false);
        $locationId = (int) DB::table('inventory_locations')->insertGetId([
            'tenant_id' => $this->tenantId, 'code' => 'MAIN', 'name' => 'Main', 'active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $control = $this->app->make(OutboundControl::class);

        $control->configure($this->connectionId, [$locationId], 'fixed', '0', 30, 60, true, 'vendolum');
        $this->assertSame(1, OutboundItem::query()->where('kind', 'price')->count());
        $this->assertTrue(OutboundSettingsData::of(Connection::query()->findOrFail($this->connectionId), [])->priceSync);

        $control->configure($this->connectionId, [$locationId], 'fixed', '0', 30, 60, false, 'vendolum');
        $this->assertSame(0, OutboundItem::query()->where('kind', 'price')->count());
    }

    public function test_the_price_flag_is_enforced_when_enabling_price_sync(): void
    {
        $this->world(priceSync: false);
        $this->disableFeature('channels.price-sync');

        try {
            $this->app->make(OutboundControl::class)->configure($this->connectionId, [], 'fixed', '0', 30, 60, true, 'vendolum');
            $this->fail('Price sync was enabled with the flag off.');
        } catch (InvalidChannelOperation $exception) {
            $this->assertSame('feature_disabled', $exception->reason);
        }
    }

    public function test_another_tenants_connection_is_not_found_when_configuring_price_sync(): void
    {
        $this->world(priceSync: false);
        $otherTenant = (int) DB::table('tenants')->insertGetId([
            'name' => 'Other', 'slug' => 'other-'.bin2hex(random_bytes(4)), 'country_code' => 'HU', 'currency_code' => 'HUF',
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $foreign = (int) DB::table('channels_connections')->insertGetId([
            'tenant_id' => $otherTenant, 'connector' => 'fake', 'name' => 'Foreign shop', 'status' => 'active', 'mode' => 'shadow',
            'base_url' => 'https://other.example.com', 'created_at' => now(), 'updated_at' => now(),
        ]);

        try {
            $this->app->make(OutboundControl::class)->configure($foreign, [], 'fixed', '0', 30, 60, true, 'vendolum');
            $this->fail('A foreign connection was reachable.');
        } catch (InvalidChannelOperation $exception) {
            $this->assertSame('connection_not_found', $exception->reason);
        }

        $this->assertSame(0, OutboundItem::query()->withoutGlobalScopes()->where('connection_id', $foreign)->count());
    }

    public function test_a_price_item_pointing_at_another_tenants_link_is_failed_and_never_sent(): void
    {
        $this->world();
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
            'tenant_id' => $this->tenantId, 'connection_id' => $this->connectionId, 'link_id' => $foreignLink, 'kind' => 'price',
            'status' => 'dirty', 'not_before' => now()->subMinute(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->sync();

        $this->assertSame(0, $this->connector->calls('pushPrices'));
        $this->assertSame('failed', DB::table('channels_outbound_items')->where('id', $itemId)->value('status'));
        $this->assertSame('link_mismatch', DB::table('channels_outbound_items')->where('id', $itemId)->value('last_error_code'));
        $this->assertNull(DB::table('channels_product_links')->where('id', $foreignLink)->value('price_synced_hash'));
    }
}
