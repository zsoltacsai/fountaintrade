<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Tests;

use Carbon\CarbonImmutable;
use FountainTrade\Catalog\Contracts\ProductImageSize;
use FountainTrade\Catalog\Contracts\ProductImageSource;
use FountainTrade\Catalog\Contracts\ProductType;
use FountainTrade\Catalog\Events\ProductUpdated;
use FountainTrade\Channels\Contracts\ConnectionMode;
use FountainTrade\Channels\Contracts\ConnectionStatus;
use FountainTrade\Channels\Contracts\ConnectorFailureReason;
use FountainTrade\Channels\Contracts\ConnectorRegistry;
use FountainTrade\Channels\Contracts\InvalidChannelOperation;
use FountainTrade\Channels\Contracts\LinkStatus;
use FountainTrade\Channels\Contracts\RemoteProduct;
use FountainTrade\Channels\Contracts\Testing\StoreScenario;
use FountainTrade\Channels\Events\SyncItemFailed;
use FountainTrade\Channels\Jobs\PublishProducts;
use FountainTrade\Channels\Models\Connection;
use FountainTrade\Channels\Models\ProductLink;
use FountainTrade\Channels\Services\ProductPublisher;
use FountainTrade\Channels\Tests\Concerns\InteractsWithCatalogProducts;
use FountainTrade\Channels\Tests\Concerns\InteractsWithChannelsTenants;
use FountainTrade\Channels\Tests\Concerns\InteractsWithConnections;
use FountainTrade\Channels\Tests\Support\StubConnector;
use FountainTrade\Channels\Tests\Support\StubImageSource;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;
use Throwable;
use TypeError;

final class ProductPublishTest extends TestCase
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

    private function world(?StoreScenario $scenario = null, bool $live = true): void
    {
        $this->prepareConnections($scenario);
        $this->enableFeature('channels.product-publish');
        [$this->tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($this->tenantId);
        $this->actingAs($owner);
        Queue::fake();

        $connection = $this->connectionIn(ConnectionStatus::Active);
        $connection->forceFill([
            'mode' => $live ? ConnectionMode::Live : ConnectionMode::Shadow,
            'prices_include_tax' => true,
            'store_currency' => 'HUF',
        ])->save();
        $this->connectionId = $connection->id;

        $this->productId = $this->catalogProduct($this->tenantId, 'SKU-NEW');
        DB::table('catalog_products')->where('id', $this->productId)->update([
            'description' => 'A fine product',
            'sale_price_gross' => 1300,
            'sale_price_net' => 1024,
            'price_currency' => 'HUF',
        ]);

        Event::listen(SyncItemFailed::class, function (SyncItemFailed $event): void {
            $this->failures[] = $event;
        });
    }

    private function publisher(): ProductPublisher
    {
        return $this->app->make(ProductPublisher::class);
    }

    private function link(?int $productId = null): ?ProductLink
    {
        return ProductLink::query()->where('product_id', $productId ?? $this->productId)->first();
    }

    private function reason(callable $call): string
    {
        try {
            $call();
        } catch (InvalidChannelOperation $exception) {
            return $exception->reason;
        }

        $this->fail('The operation did not fail.');
    }

    public function test_a_selected_product_is_reserved_once_and_created_once_as_a_draft(): void
    {
        $this->world();

        $first = $this->publisher()->request($this->connectionId, [$this->productId]);
        $second = $this->publisher()->request($this->connectionId, [$this->productId]);

        $this->assertSame(1, $first->reserved);
        $this->assertSame(0, $second->reserved);
        $this->assertSame(1, $second->already);
        $this->assertSame(1, ProductLink::query()->count());
        $link = $this->link();
        $this->assertSame(LinkStatus::Publishing, $link?->status);
        $this->assertNull($link->external_id);
        $this->assertNotNull($link->publish_key);
        Queue::assertPushed(PublishProducts::class);

        $this->publisher()->run($this->connectionId);
        $this->publisher()->run($this->connectionId);

        $this->assertSame(1, $this->connector->calls('upsertProducts'));
        $this->assertSame(1, $this->connector->createCalls());
        $this->assertCount(1, $this->connector->storedProducts());
        $sent = $this->connector->upserted[0];
        $this->assertTrue($sent->draft);
        $this->assertNull($sent->externalId);
        $this->assertSame('SKU-NEW', $sent->sku);
        $this->assertSame('Product SKU-NEW', $sent->name);
        $this->assertSame('A fine product', $sent->description);
        $this->assertSame(1300, $sent->priceMinor);
        $this->assertSame('HUF', $sent->currencyCode);
        $link->refresh();
        $this->assertSame(LinkStatus::Linked, $link->status);
        $this->assertSame($this->connector->storedProducts()[0]->externalId, $link->external_id);
        $this->assertSame('SKU-NEW', $link->external_sku);
        $this->assertNotNull($link->product_synced_hash);
        $this->assertNotNull($link->price_synced_hash);
    }

    public function test_a_live_claim_blocks_a_second_run_from_calling_the_store(): void
    {
        $this->world();
        $this->publisher()->request($this->connectionId, [$this->productId]);
        ProductLink::query()->update(['publish_claimed_until' => now()->addMinutes(4)]);

        $this->publisher()->run($this->connectionId);

        $this->assertSame(0, $this->connector->calls('upsertProducts'));
        $this->assertSame(LinkStatus::Publishing, $this->link()?->status);
    }

    public function test_a_lost_create_response_is_recovered_by_the_key_without_a_second_product(): void
    {
        $this->world(new StoreScenario(loseCreateResponse: true));
        $this->publisher()->request($this->connectionId, [$this->productId]);

        $this->publisher()->run($this->connectionId);

        $link = $this->link();
        $this->assertSame(LinkStatus::Publishing, $link?->status);
        $this->assertSame(1, $link->publish_attempts);
        $this->assertTrue($link->publish_claimed_until?->isFuture());
        $this->assertCount(1, $this->connector->storedProducts());
        $key = $link->publish_key;

        $this->travel(2)->minutes();
        $this->publisher()->run($this->connectionId);

        $this->assertCount(1, $this->connector->storedProducts());
        $this->assertSame(1, $this->connector->createCalls());
        $link->refresh();
        $this->assertSame(LinkStatus::Linked, $link->status);
        $this->assertSame($key, $link->publish_key);
        $this->assertSame($this->connector->storedProducts()[0]->externalId, $link->external_id);
    }

    public function test_a_sku_held_in_the_store_without_our_key_becomes_a_conflict_and_is_never_linked_silently(): void
    {
        $this->world(new StoreScenario(products: [new RemoteProduct('7', null, 'SKU-NEW', 'Someone else', true, '1')]));
        $this->publisher()->request($this->connectionId, [$this->productId]);

        $this->publisher()->run($this->connectionId);

        $link = $this->link();
        $this->assertSame(LinkStatus::Conflict, $link?->status);
        $this->assertSame('sku_taken', $link->warning);
        $this->assertNull($link->external_id);
        $this->assertCount(1, $this->connector->storedProducts());
        $this->assertSame('sku_taken', $this->failures[0]->errorCode);
    }

    public function test_more_store_products_with_the_same_sku_are_ambiguous(): void
    {
        $this->world(new StoreScenario(products: [
            new RemoteProduct('7', null, 'SKU-NEW', 'One', true, '1'),
            new RemoteProduct('8', null, 'SKU-NEW', 'Two', true, '1'),
        ]));
        $this->publisher()->request($this->connectionId, [$this->productId]);

        $this->publisher()->run($this->connectionId);

        $this->assertSame('sku_ambiguous', $this->link()?->warning);
        $this->assertCount(2, $this->connector->storedProducts());
    }

    public function test_a_product_without_a_sku_is_a_conflict_and_never_reaches_the_store(): void
    {
        $this->world();
        $blank = $this->catalogProduct($this->tenantId, '');

        $result = $this->publisher()->request($this->connectionId, [$blank]);

        $this->assertSame(1, $result->conflicts);
        $this->assertSame(LinkStatus::Conflict, $this->link($blank)?->status);
        $this->assertSame('sku_missing', $this->link($blank)->warning);
        $this->publisher()->run($this->connectionId);
        $this->assertSame(0, $this->connector->calls('upsertProducts'));
    }

    public function test_the_same_publish_key_with_another_sku_in_the_store_is_a_conflict_not_an_overwrite(): void
    {
        $this->world(new StoreScenario(products: [new RemoteProduct('7', null, 'OTHER-SKU', 'Other', true, '1', publishKey: 'key-1')]));
        $this->publisher()->request($this->connectionId, [$this->productId]);
        ProductLink::query()->update(['publish_key' => 'key-1']);

        $this->publisher()->run($this->connectionId);

        $this->assertSame('publish_key_conflict', $this->link()?->warning);
        $this->assertSame(LinkStatus::Conflict, $this->link()->status);
        $this->assertSame('OTHER-SKU', $this->connector->storedProducts()[0]->sku);
    }

    public function test_a_sku_change_after_publishing_updates_the_same_store_product(): void
    {
        $this->world();
        $this->publisher()->request($this->connectionId, [$this->productId]);
        $this->publisher()->run($this->connectionId);
        $externalId = $this->link()?->external_id;
        DB::table('catalog_products')->where('id', $this->productId)->update(['sku' => 'SKU-RENAMED']);

        event(new ProductUpdated($this->tenantId, $this->productId, 'SKU-RENAMED', 'Product SKU-NEW', ProductType::RawMaterial, null, now()->toImmutable()));
        $this->assertNotNull($this->link()->product_dirty_at);
        $this->publisher()->run($this->connectionId);

        $link = $this->link();
        $this->assertSame($externalId, $link->external_id);
        $this->assertSame('SKU-RENAMED', $link->external_sku);
        $this->assertNull($link->product_dirty_at);
        $this->assertCount(1, $this->connector->storedProducts());
        $this->assertSame('SKU-RENAMED', $this->connector->storedProducts()[0]->sku);
        $this->assertSame(1, $this->connector->createCalls());
        $this->assertSame($externalId, $this->connector->upserted[1]->externalId);
    }

    public function test_renaming_the_sku_to_one_the_store_already_holds_is_rejected_and_keeps_the_old_one(): void
    {
        $this->world(new StoreScenario(products: [new RemoteProduct('7', null, 'SKU-TAKEN', 'Held', true, '1')]));
        $this->publisher()->request($this->connectionId, [$this->productId]);
        $this->publisher()->run($this->connectionId);
        DB::table('catalog_products')->where('id', $this->productId)->update(['sku' => 'SKU-TAKEN']);

        event(new ProductUpdated($this->tenantId, $this->productId, 'SKU-TAKEN', 'Product SKU-NEW', ProductType::RawMaterial, null, now()->toImmutable()));
        $this->publisher()->run($this->connectionId);

        $link = $this->link();
        $this->assertSame(LinkStatus::Linked, $link?->status);
        $this->assertSame('SKU-NEW', $link->external_sku);
        $this->assertSame('sku_conflict', $link->warning);
        $this->assertNull($link->product_dirty_at);
        $skus = array_map(static fn (RemoteProduct $product): ?string => $product->sku, $this->connector->storedProducts());
        $this->assertContains('SKU-NEW', $skus);
        $this->assertSame('sku_conflict', $this->failures[0]->errorCode);
    }

    public function test_a_product_linked_by_the_wizard_is_not_pushed_back_to_the_store(): void
    {
        $this->world();
        ProductLink::query()->create([
            'connection_id' => $this->connectionId,
            'product_id' => $this->productId,
            'external_id' => '101',
            'external_sku' => 'SKU-NEW',
            'status' => LinkStatus::Linked,
            'matched_by' => 'sku',
        ]);

        $result = $this->publisher()->request($this->connectionId, [$this->productId]);
        event(new ProductUpdated($this->tenantId, $this->productId, 'SKU-NEW', 'Renamed', ProductType::RawMaterial, null, now()->toImmutable()));
        $this->publisher()->run($this->connectionId);

        $this->assertSame(1, $result->already);
        $this->assertNull($this->link()?->product_dirty_at);
        $this->assertSame(0, $this->connector->calls('upsertProducts'));
    }

    public function test_an_archived_or_missing_product_cannot_be_published(): void
    {
        $this->world();
        $archived = $this->catalogProduct($this->tenantId, 'SKU-OLD', archived: true);

        $result = $this->publisher()->request($this->connectionId, [$archived, 999999]);

        $this->assertSame(1, $result->skipped);
        $this->assertSame(1, $result->notFound);
        $this->assertSame(0, ProductLink::query()->count());
        Queue::assertNotPushed(PublishProducts::class);
    }

    public function test_shadow_mode_never_calls_the_store(): void
    {
        $this->world(live: false);
        $this->publisher()->request($this->connectionId, [$this->productId]);

        $this->assertNull($this->publisher()->run($this->connectionId));

        $this->assertSame(0, $this->connector->calls('upsertProducts'));
        $this->assertSame(LinkStatus::Publishing, $this->link()?->status);
    }

    public function test_a_connector_that_cannot_publish_blocks_the_request(): void
    {
        $this->world();
        $this->app->make(ConnectorRegistry::class)->register('stub', new StubConnector('stub'));
        Connection::query()->whereKey($this->connectionId)->update(['connector' => 'stub']);

        $this->assertSame('publish_unsupported', $this->reason(fn () => $this->publisher()->request($this->connectionId, [$this->productId])));
        $this->assertSame(0, ProductLink::query()->count());
    }

    public function test_eight_failed_attempts_stop_the_retries_and_a_manual_request_starts_again(): void
    {
        $this->world();
        $this->connector->failure = ConnectorFailureReason::Timeout;
        $this->publisher()->request($this->connectionId, [$this->productId]);

        for ($attempt = 0; $attempt < ProductPublisher::MAX_ATTEMPTS; $attempt++) {
            $this->publisher()->run($this->connectionId);
            $this->travel(2)->days();
        }

        $link = $this->link();
        $this->assertSame(ProductPublisher::MAX_ATTEMPTS, $link?->publish_attempts);
        $this->assertSame('publish_failed', $link->warning);
        $this->assertSame(LinkStatus::Publishing, $link->status);
        $calls = $this->connector->calls('upsertProducts');
        $this->publisher()->run($this->connectionId);
        $this->assertSame($calls, $this->connector->calls('upsertProducts'));
        $this->assertSame('publish_failed', $this->failures[0]->errorCode);

        $this->connector->failure = null;
        $again = $this->publisher()->request($this->connectionId, [$this->productId]);
        $this->publisher()->run($this->connectionId);

        $this->assertSame(1, $again->reserved);
        $this->assertSame(LinkStatus::Linked, $this->link()->status);
        $this->assertSame(1, $this->connector->createCalls());
    }

    public function test_the_feature_flag_the_permission_and_the_tenant_are_enforced(): void
    {
        $this->world();

        $this->assertSame('connection_not_found', $this->reason(fn () => $this->publisher()->request(999999, [$this->productId])));

        $this->actingAs($this->addMember($this->tenantId, SystemRole::Cashier));
        try {
            $this->publisher()->request($this->connectionId, [$this->productId]);
            $this->fail('A cashier published a product.');
        } catch (AuthorizationException) {
            $this->addToAssertionCount(1);
        }

        [$other, $owner] = $this->tenantWithMember();
        $this->actAsTenant($other);
        $this->actingAs($owner);
        $this->assertSame('connection_not_found', $this->reason(fn () => $this->publisher()->request($this->connectionId, [$this->productId])));
        $this->assertSame(0, ProductLink::query()->withoutGlobalScopes()->count());

        $this->disableFeature('channels.product-publish');
        $this->assertSame('feature_disabled', $this->reason(fn () => $this->publisher()->request($this->connectionId, [$this->productId])));
    }

    public function test_a_revoked_entitlement_stops_the_queued_job_before_any_store_call(): void
    {
        $this->world();
        $this->publisher()->request($this->connectionId, [$this->productId]);
        $this->app->make(Entitlements::class)->disableModuleForTenant($this->tenantId, 'channels');

        $this->assertNull($this->publisher()->run($this->connectionId, $this->tenantId));
        (new PublishProducts($this->tenantId, $this->connectionId))->handle($this->publisher());

        $this->assertSame(0, $this->connector->calls('upsertProducts'));
        $this->assertSame(LinkStatus::Publishing, $this->link()?->status);
    }

    public function test_a_job_with_a_foreign_tenant_or_connection_argument_never_reaches_the_store(): void
    {
        $this->world();
        $this->publisher()->request($this->connectionId, [$this->productId]);
        [$other, $owner] = $this->tenantWithMember();

        $this->assertNull($this->publisher()->run($this->connectionId, $other));
        (new PublishProducts($other, $this->connectionId))->handle($this->publisher());

        $this->actAsTenant($other);
        $this->actingAs($owner);
        $this->assertNull($this->publisher()->run($this->connectionId, $other));
        (new PublishProducts($other, $this->connectionId))->handle($this->publisher());
        $this->assertNull($this->publisher()->run($this->connectionId, $this->tenantId));

        $this->assertSame(0, $this->connector->calls('upsertProducts'));
        $this->actAsTenant($this->tenantId);
        $this->assertSame(LinkStatus::Publishing, $this->link()?->status);
        $this->assertSame(0, $this->link()->publish_attempts);
    }

    public function test_a_link_pointing_at_a_product_of_another_tenant_is_never_sent(): void
    {
        $this->world();
        [$other] = $this->tenantWithMember();
        $foreign = $this->catalogProduct($other, 'SKU-FOREIGN');
        DB::table('channels_product_links')->insert([
            'tenant_id' => $this->tenantId,
            'connection_id' => $this->connectionId,
            'product_id' => $foreign,
            'status' => LinkStatus::Publishing->value,
            'matched_by' => 'publish',
            'publish_key' => 'forged-key',
            'publish_attempts' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->publisher()->run($this->connectionId, $this->tenantId);

        $this->assertSame(0, $this->connector->calls('upsertProducts'));
        $this->assertNotSame(LinkStatus::Linked, ProductLink::query()->where('product_id', $foreign)->first()?->status);
        $this->assertSame([], array_map(static fn ($item): string => $item->sku, $this->connector->upserted));
    }

    public function test_the_http_endpoints_answer_and_hide_other_tenants(): void
    {
        $this->world();
        $ownProduct = $this->catalogProduct($this->tenantId, 'SKU-OWN');
        $this->publisher()->request($this->connectionId, [$ownProduct]);

        $this->postJson(route('channels.publish.store', $this->connectionId), ['product_ids' => [$this->productId]])
            ->assertStatus(202)
            ->assertJsonPath('reserved', 1);
        $this->getJson(route('channels.publish.candidates', $this->connectionId).'?term=SKU')
            ->assertOk()
            ->assertJsonCount(0, 'data');
        $this->postJson(route('channels.publish.store', $this->connectionId), ['product_ids' => []])->assertUnprocessable();

        [$other, $owner] = $this->tenantWithMember();
        $this->actAsTenant($other);
        $this->actingAs($owner);

        $this->postJson(route('channels.publish.store', $this->connectionId), ['product_ids' => [$this->productId]])->assertNotFound();
        $this->getJson(route('channels.publish.candidates', $this->connectionId).'?term=SKU')->assertNotFound();
    }

    private function withImage(StubImageSource $source, bool $stored = true): void
    {
        $this->app->instance(ProductImageSource::class, $source);

        if ($stored) {
            DB::table('catalog_products')->where('id', $this->productId)->update(['image_version' => 'v1']);
        }
    }

    public function test_a_new_product_with_an_image_gets_a_temporary_url_on_creation_and_none_on_later_updates(): void
    {
        $this->world();
        $source = new StubImageSource;
        $this->withImage($source);

        $this->publisher()->request($this->connectionId, [$this->productId]);
        $this->publisher()->run($this->connectionId);

        $image = $this->connector->upserted[0]->image;
        $this->assertNotNull($image);
        $this->assertSame(StubImageSource::URL, $image->url);
        $this->assertSame('v1', $image->version);
        $this->assertSame([[$this->productId, ProductImageSize::Original]], $source->calls);

        DB::table('catalog_products')->where('id', $this->productId)->update(['name' => 'Renamed']);
        event(new ProductUpdated($this->tenantId, $this->productId, 'SKU-NEW', 'Renamed', ProductType::RawMaterial, null, now()->toImmutable()));
        $this->publisher()->run($this->connectionId);

        $this->assertCount(2, $this->connector->upserted);
        $this->assertNull($this->connector->upserted[1]->image);
        $this->assertCount(1, $source->calls);
    }

    public function test_a_product_without_a_stored_image_is_created_without_asking_the_catalog_for_one(): void
    {
        $this->world();
        $source = new StubImageSource;
        $this->withImage($source, false);

        $this->publisher()->request($this->connectionId, [$this->productId]);
        $this->publisher()->run($this->connectionId);

        $this->assertNull($this->connector->upserted[0]->image);
        $this->assertSame([], $source->calls);
        $this->assertSame(LinkStatus::Linked, $this->link()?->status);
    }

    public function test_an_unavailable_catalog_never_blocks_the_publish(): void
    {
        $this->world();
        $this->withImage(new StubImageSource(unavailable: true));

        $this->publisher()->request($this->connectionId, [$this->productId]);
        $this->publisher()->run($this->connectionId);

        $this->assertNull($this->connector->upserted[0]->image);
        $this->assertSame(LinkStatus::Linked, $this->link()?->status);
        $this->assertSame([], $this->failures);
    }

    public function test_a_missing_image_file_never_blocks_the_publish(): void
    {
        $this->world();
        $this->withImage(new StubImageSource(missing: true));

        $this->publisher()->request($this->connectionId, [$this->productId]);
        $this->publisher()->run($this->connectionId);

        $this->assertNull($this->connector->upserted[0]->image);
        $this->assertSame(LinkStatus::Linked, $this->link()?->status);
        $this->assertSame([], $this->failures);
    }

    public function test_the_signed_image_url_never_reaches_the_link_the_failure_events_or_the_debug_output(): void
    {
        $this->world(new StoreScenario(loseCreateResponse: true));
        $this->withImage(new StubImageSource);

        $this->publisher()->request($this->connectionId, [$this->productId]);
        $this->publisher()->run($this->connectionId);

        $image = $this->connector->upserted[0]->image;
        $this->assertNotNull($image);
        $dump = print_r($image, true);
        $this->assertStringContainsString('[redacted]', $dump);
        $this->assertStringNotContainsString('canary-signature-9876', $dump);
        $this->assertStringNotContainsString('canary-signature-9876', serialize($this->failures));
        $this->assertStringNotContainsString('canary-signature-9876', (string) json_encode(DB::table('channels_product_links')->get()));
    }

    /**
     * @return array<string, array{0: Throwable}>
     */
    public static function imageFailures(): array
    {
        return [
            'runtime failure' => [new RuntimeException('timeout fetching '.StubImageSource::URL)],
            'type error' => [new TypeError('bad value '.StubImageSource::URL)],
        ];
    }

    #[DataProvider('imageFailures')]
    public function test_any_failure_of_the_image_source_never_blocks_the_publish_and_never_logs_the_url(Throwable $failure): void
    {
        $this->world();
        $this->withImage(new StubImageSource(throws: $failure));
        $log = Log::spy();

        $this->publisher()->request($this->connectionId, [$this->productId]);
        $this->publisher()->run($this->connectionId);

        $this->assertNull($this->connector->upserted[0]->image);
        $this->assertSame(LinkStatus::Linked, $this->link()?->status);
        $this->assertSame([], $this->failures);
        $log->shouldHaveReceived('warning')->withArgs(static fn (string $message, array $context = []): bool => $message === 'channels.publish.image_skipped'
            && $context['reason'] === $failure::class
            && ! str_contains((string) json_encode($context), 'canary-signature-9876'))->once();
    }

    public function test_an_image_source_that_cannot_be_resolved_never_blocks_the_publish(): void
    {
        $this->world();
        DB::table('catalog_products')->where('id', $this->productId)->update(['image_version' => 'v1']);
        $this->app->bind(ProductImageSource::class, static fn () => throw new RuntimeException('catalog not bound '.StubImageSource::URL));
        $log = Log::spy();

        $this->publisher()->request($this->connectionId, [$this->productId]);
        $this->publisher()->run($this->connectionId);

        $this->assertNull($this->connector->upserted[0]->image);
        $this->assertSame(LinkStatus::Linked, $this->link()?->status);
        $log->shouldHaveReceived('warning')->withArgs(static fn (string $message, array $context = []): bool => $message === 'channels.publish.image_skipped'
            && ! str_contains((string) json_encode($context), 'canary-signature-9876'))->once();
    }
}
