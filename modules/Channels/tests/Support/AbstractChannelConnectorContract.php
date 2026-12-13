<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Tests\Support;

use Carbon\CarbonImmutable;
use Closure;
use FountainTrade\Channels\Contracts\ChannelConnector;
use FountainTrade\Channels\Contracts\ConnectionAccess;
use FountainTrade\Channels\Contracts\ConnectorFailure;
use FountainTrade\Channels\Contracts\ConnectorFailureReason;
use FountainTrade\Channels\Contracts\InvalidChannelOperation;
use FountainTrade\Channels\Contracts\OutboundPrice;
use FountainTrade\Channels\Contracts\OutboundProduct;
use FountainTrade\Channels\Contracts\OutboundStock;
use FountainTrade\Channels\Contracts\OutboundTarget;
use FountainTrade\Channels\Contracts\PriceBasis;
use FountainTrade\Channels\Contracts\PushItemResult;
use FountainTrade\Channels\Contracts\PushResult;
use FountainTrade\Channels\Contracts\PushStatus;
use FountainTrade\Channels\Contracts\RemoteOrder;
use FountainTrade\Channels\Contracts\RemoteOrderLine;
use FountainTrade\Channels\Contracts\RemoteProduct;
use FountainTrade\Channels\Contracts\RemoteWebhook;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

abstract class AbstractChannelConnectorContract extends TestCase
{
    protected const string SECRET = 'cs_canary-9876543210';

    abstract protected function makeConnector(StoreScenario $scenario): ChannelConnector;

    /**
     * @return array<string, string>
     */
    protected function webhookHeaders(string $rawBody, string $secret): array
    {
        return [FakeConnector::SIGNATURE_HEADER => FakeConnector::signature($rawBody, $secret)];
    }

    protected function webhookBody(string $deliveryId = 'd-1'): string
    {
        return json_encode(['id' => $deliveryId, 'topic' => 'order.updated', 'resource' => 'order', 'resource_id' => '501'], JSON_THROW_ON_ERROR);
    }

    protected function access(): ConnectionAccess
    {
        return new ConnectionAccess(new OutboundTarget('https://shop.example', 'shop.example', '93.184.216.34'), ['key' => 'ck_public', 'secret' => self::SECRET]);
    }

    /**
     * @return iterable<string, array{ConnectorFailureReason}>
     */
    public static function failureReasons(): iterable
    {
        foreach (ConnectorFailureReason::cases() as $reason) {
            yield $reason->value => [$reason];
        }
    }

    public function test_the_capabilities_are_consistent(): void
    {
        $capabilities = $this->makeConnector(new StoreScenario)->capabilities();

        $this->assertGreaterThan(0, $capabilities->batchSize);
        $this->assertNotEmpty($capabilities->fieldGroups);

        foreach ($capabilities->fieldGroups as $group) {
            $this->assertTrue($capabilities->supports($group));
        }

        if ($capabilities->searchesMetadata) {
            $this->assertTrue($capabilities->storesMetadata);
        }
    }

    public function test_verify_describes_the_store(): void
    {
        $profile = $this->makeConnector(new StoreScenario)->verify($this->access());

        $this->assertNotSame('', $profile->name);
        $this->assertSame(3, strlen($profile->currencyCode));
    }

    #[DataProvider('failureReasons')]
    public function test_every_read_and_write_operation_reports_the_failure_reason(ConnectorFailureReason $reason): void
    {
        $retryAfter = $reason === ConnectorFailureReason::RateLimited ? 60 : null;
        $operations = [
            'verify' => fn (ChannelConnector $c) => $c->verify($this->access()),
            'listProducts' => fn (ChannelConnector $c) => $c->listProducts($this->access(), null, 10),
            'pushStock' => fn (ChannelConnector $c) => $c->pushStock($this->access(), [new OutboundStock('1', '1')]),
            'pushPrices' => fn (ChannelConnector $c) => $c->pushPrices($this->access(), [new OutboundPrice('1', 100, 'HUF', PriceBasis::Gross)]),
            'upsertProducts' => fn (ChannelConnector $c) => $c->upsertProducts($this->access(), [$this->outbound('key-f', 'SKU-F')]),
            'registerWebhooks' => fn (ChannelConnector $c) => $c->registerWebhooks($this->access(), 'https://app.example/hooks/x', self::SECRET),
            'removeWebhooks' => fn (ChannelConnector $c) => $c->removeWebhooks($this->access(), ['w1']),
            'fetchOrder' => fn (ChannelConnector $c) => $c->fetchOrder($this->access(), '1'),
            'listOrdersModifiedSince' => fn (ChannelConnector $c) => $c->listOrdersModifiedSince($this->access(), CarbonImmutable::parse('2026-01-01'), null, 10),
        ];

        foreach ($operations as $name => $call) {
            $this->assertFailsWith($reason, $retryAfter, $name, $call, $this->makeConnector((new StoreScenario)->withFailure($reason, $retryAfter)));
        }
    }

    public function test_listing_products_pages_through_the_whole_catalogue_once(): void
    {
        $connector = $this->makeConnector(new StoreScenario(products: $this->products(5)));
        $seen = [];
        $cursor = null;
        $pages = 0;

        do {
            $page = $connector->listProducts($this->access(), $cursor, 2);
            $this->assertLessThanOrEqual(2, count($page->items));

            foreach ($page->items as $item) {
                $seen[] = $item->externalId;
            }

            $cursor = $page->nextCursor;
            $pages++;
        } while ($cursor !== null && $pages < 10);

        $this->assertSame(3, $pages);
        $this->assertSame(['1', '2', '3', '4', '5'], $seen);
    }

    public function test_an_empty_store_lists_nothing(): void
    {
        $page = $this->makeConnector(new StoreScenario)->listProducts($this->access(), null, 10);

        $this->assertSame([], $page->items);
        $this->assertNull($page->nextCursor);
    }

    public function test_pushing_stock_sets_the_absolute_quantity_per_item(): void
    {
        $connector = $this->makeConnector(new StoreScenario(products: $this->products(2)));

        $result = $connector->pushStock($this->access(), [new OutboundStock('1', '7'), new OutboundStock('2', '0')]);

        $this->assertSame(PushStatus::Ok, $this->item($result, '1')->status);
        $this->assertSame(PushStatus::Ok, $this->item($result, '2')->status);
        $stock = $this->stockById($connector);
        $this->assertEqualsWithDelta(7.0, $stock['1'], 0.0001);
        $this->assertEqualsWithDelta(0.0, $stock['2'], 0.0001);
    }

    public function test_a_partly_failing_stock_batch_answers_per_item(): void
    {
        $connector = $this->makeConnector(new StoreScenario(products: $this->products(3), rejectedExternalIds: ['2'], missingExternalIds: ['3']));

        $result = $connector->pushStock($this->access(), [new OutboundStock('1', '5'), new OutboundStock('2', '5'), new OutboundStock('3', '5'), new OutboundStock('99', '5')]);

        $this->assertSame(PushStatus::Ok, $this->item($result, '1')->status);
        $this->assertSame(PushStatus::Rejected, $this->item($result, '2')->status);
        $this->assertNotNull($this->item($result, '2')->errorCode);
        $this->assertSame(PushStatus::Rejected, $this->item($result, '3')->status);
        $this->assertSame('remote_missing', $this->item($result, '3')->errorCode);
        $this->assertSame('remote_missing', $this->item($result, '99')->errorCode);
        $stock = $this->stockById($connector);
        $this->assertEqualsWithDelta(5.0, $stock['1'], 0.0001);
        $this->assertEqualsWithDelta(10.0, $stock['2'], 0.0001);
    }

    public function test_pushing_prices_changes_the_price_and_answers_per_item(): void
    {
        $connector = $this->makeConnector(new StoreScenario(products: $this->products(2), missingExternalIds: ['2']));

        $result = $connector->pushPrices($this->access(), [new OutboundPrice('1', 12900, 'HUF', PriceBasis::Gross), new OutboundPrice('2', 500, 'HUF', PriceBasis::Gross)]);

        $this->assertSame(PushStatus::Ok, $this->item($result, '1')->status);
        $this->assertSame('remote_missing', $this->item($result, '2')->errorCode);
        $this->assertSame(12900, $connector->listProducts($this->access(), null, 10)->items[0]->priceMinor);
    }

    public function test_creating_a_product_twice_with_the_same_publish_key_creates_it_once(): void
    {
        $connector = $this->makeConnector(new StoreScenario);
        $product = $this->outbound('key-1', 'SKU-NEW');

        $first = $connector->upsertProducts($this->access(), [$product]);
        $second = $connector->upsertProducts($this->access(), [$product]);

        $this->assertSame(PushStatus::Ok, $this->item($first, 'key-1')->status);
        $this->assertNotNull($this->item($first, 'key-1')->externalId);
        $this->assertSame($this->item($first, 'key-1')->externalId, $this->item($second, 'key-1')->externalId);
        $this->assertCount(1, $connector->listProducts($this->access(), null, 10)->items);
    }

    public function test_a_lost_create_response_is_recovered_by_the_publish_key_without_a_second_product(): void
    {
        $connector = $this->makeConnector(new StoreScenario(loseCreateResponse: true));
        $product = $this->outbound('key-2', 'SKU-LOST');

        $this->assertFailsWith(ConnectorFailureReason::Timeout, null, 'upsertProducts', fn (ChannelConnector $c) => $c->upsertProducts($this->access(), [$product]), $connector);

        $retry = $connector->upsertProducts($this->access(), [$product]);

        $items = $connector->listProducts($this->access(), null, 10)->items;
        $this->assertCount(1, $items);
        $this->assertSame($items[0]->externalId, $this->item($retry, 'key-2')->externalId);
        $this->assertSame('key-2', $items[0]->publishKey);
    }

    public function test_the_secrets_stay_out_of_failures_output_and_exported_forms(): void
    {
        $log = tempnam(sys_get_temp_dir(), 'channels-log');
        $previous = ini_set('error_log', (string) $log);
        ob_start();

        try {
            foreach (ConnectorFailureReason::cases() as $reason) {
                $connector = $this->makeConnector((new StoreScenario)->withFailure($reason, 30));

                foreach ([
                    fn () => $connector->verify($this->access()),
                    fn () => $connector->pushStock($this->access(), [new OutboundStock('1', '1')]),
                    fn () => $connector->registerWebhooks($this->access(), 'https://app.example/hooks/x', self::SECRET),
                ] as $call) {
                    try {
                        $call();
                    } catch (ConnectorFailure $failure) {
                        $this->assertNoSecret($failure, $reason->value);
                    }
                }
            }
        } finally {
            $output = (string) ob_get_clean();
            ini_set('error_log', (string) $previous);
        }

        $this->assertStringNotContainsString(self::SECRET, $output);
        $this->assertStringNotContainsString(self::SECRET, (string) file_get_contents((string) $log));
        unlink((string) $log);

        $access = $this->access();
        $this->assertStringNotContainsString(self::SECRET, var_export($access, true));
        $this->assertStringNotContainsString(self::SECRET, print_r($access, true));
        $this->assertStringNotContainsString(self::SECRET, (string) json_encode($access));
        $this->expectException(InvalidChannelOperation::class);
        serialize($access);
    }

    public function test_the_same_publish_key_with_a_different_product_is_a_conflict_not_an_overwrite(): void
    {
        $connector = $this->makeConnector(new StoreScenario);
        $connector->upsertProducts($this->access(), [$this->outbound('key-9', 'SKU-ONE')]);

        $result = $connector->upsertProducts($this->access(), [$this->outbound('key-9', 'SKU-OTHER')]);

        $this->assertSame(PushStatus::Rejected, $this->item($result, 'key-9')->status);
        $this->assertSame('publish_key_conflict', $this->item($result, 'key-9')->errorCode);
        $items = $connector->listProducts($this->access(), null, 10)->items;
        $this->assertCount(1, $items);
        $this->assertSame('SKU-ONE', $items[0]->sku);
    }

    public function test_the_same_publish_key_with_the_same_product_updates_it_in_place(): void
    {
        $connector = $this->makeConnector(new StoreScenario);
        $connector->upsertProducts($this->access(), [$this->outbound('key-8', 'SKU-SAME')]);

        $renamed = new OutboundProduct('key-8', null, 'SKU-SAME', 'Renamed', 'Description', 3000, 'HUF', '3');
        $this->assertSame(PushStatus::Ok, $this->item($connector->upsertProducts($this->access(), [$renamed]), 'key-8')->status);

        $items = $connector->listProducts($this->access(), null, 10)->items;
        $this->assertCount(1, $items);
        $this->assertSame('Renamed', $items[0]->name);
    }

    public function test_updating_a_missing_remote_product_is_rejected_for_that_item(): void
    {
        $result = $this->makeConnector(new StoreScenario)->upsertProducts($this->access(), [new OutboundProduct('key-3', '404', 'SKU', 'Name', null, 100, 'HUF', null)]);

        $this->assertSame(PushStatus::Rejected, $this->item($result, 'key-3')->status);
        $this->assertSame('remote_missing', $this->item($result, 'key-3')->errorCode);
    }

    public function test_registering_and_removing_webhooks(): void
    {
        $connector = $this->makeConnector(new StoreScenario);

        $hooks = $connector->registerWebhooks($this->access(), 'https://app.example/hooks/abc', self::SECRET);

        $this->assertNotEmpty($hooks);
        $this->assertInstanceOf(RemoteWebhook::class, $hooks[0]);

        $connector->removeWebhooks($this->access(), array_map(static fn (RemoteWebhook $hook): string => $hook->externalId, $hooks));
        $this->addToAssertionCount(1);
    }

    public function test_a_correctly_signed_webhook_becomes_a_notice(): void
    {
        $connector = $this->makeConnector(new StoreScenario);
        $body = $this->webhookBody();

        $notice = $connector->verifyWebhook($body, $this->webhookHeaders($body, 'secret-a'), ['secret-a']);

        $this->assertNotNull($notice);
        $this->assertSame('d-1', $notice->deliveryId);
        $this->assertSame('order', $notice->resourceType);
        $this->assertSame('501', $notice->externalId);
        $this->assertSame(hash('sha256', $body), $notice->payloadHash);
    }

    public function test_a_wrong_or_missing_signature_is_not_accepted(): void
    {
        $connector = $this->makeConnector(new StoreScenario);
        $body = $this->webhookBody();

        $this->assertNull($connector->verifyWebhook($body, $this->webhookHeaders($body, 'other'), ['secret-a']));
        $this->assertNull($connector->verifyWebhook($body, [], ['secret-a']));
        $this->assertNull($connector->verifyWebhook($body.' ', $this->webhookHeaders($body, 'secret-a'), ['secret-a']));
        $this->assertNull($connector->verifyWebhook($body, $this->webhookHeaders($body, 'secret-a'), []));
    }

    public function test_both_secrets_are_accepted_while_a_rotation_overlaps(): void
    {
        $connector = $this->makeConnector(new StoreScenario);
        $body = $this->webhookBody();

        $this->assertNotNull($connector->verifyWebhook($body, $this->webhookHeaders($body, 'old'), ['new', 'old']));
        $this->assertNotNull($connector->verifyWebhook($body, $this->webhookHeaders($body, 'new'), ['new', 'old']));
    }

    public function test_a_signed_but_malformed_payload_is_an_invalid_response(): void
    {
        $connector = $this->makeConnector(new StoreScenario);
        $body = '{"unexpected":true}';

        $this->assertFailsWith(
            ConnectorFailureReason::InvalidResponse,
            null,
            'verifyWebhook',
            fn (ChannelConnector $c) => $c->verifyWebhook($body, $this->webhookHeaders($body, 'secret-a'), ['secret-a']),
            $connector,
        );
    }

    public function test_fetching_an_order_returns_it_or_null(): void
    {
        $connector = $this->makeConnector(new StoreScenario(orders: [$this->order('501', '2026-12-01 10:00:00')]));

        $this->assertSame('501', $connector->fetchOrder($this->access(), '501')?->externalId);
        $this->assertNull($connector->fetchOrder($this->access(), '999'));
    }

    public function test_listing_orders_by_modification_time_pages_in_order(): void
    {
        $connector = $this->makeConnector(new StoreScenario(orders: [
            $this->order('3', '2026-12-03 10:00:00'),
            $this->order('1', '2026-12-01 10:00:00'),
            $this->order('2', '2026-12-02 10:00:00'),
            $this->order('4', '2026-12-04 10:00:00'),
        ]));
        $since = CarbonImmutable::parse('2026-12-02 10:00:00');

        $first = $connector->listOrdersModifiedSince($this->access(), $since, null, 2);
        $second = $connector->listOrdersModifiedSince($this->access(), $since, $first->nextCursor, 2);

        $this->assertSame(['2', '3'], array_map(static fn (RemoteOrder $o): string => $o->externalId, $first->items));
        $this->assertNotNull($first->nextCursor);
        $this->assertSame(['4'], array_map(static fn (RemoteOrder $o): string => $o->externalId, $second->items));
        $this->assertNull($second->nextCursor);
    }

    /**
     * @return list<RemoteProduct>
     */
    protected function products(int $count): array
    {
        $products = [];

        for ($i = 1; $i <= $count; $i++) {
            $products[] = new RemoteProduct((string) $i, null, 'SKU-'.$i, 'Product '.$i, true, '10', 1000 * $i);
        }

        return $products;
    }

    /**
     * @param  Closure(ChannelConnector): mixed  $call
     */
    private function assertFailsWith(ConnectorFailureReason $reason, ?int $retryAfter, string $operation, Closure $call, ChannelConnector $connector): void
    {
        try {
            $call($connector);
        } catch (ConnectorFailure $failure) {
            $this->assertSame($reason, $failure->reason, $operation);
            $this->assertSame($retryAfter, $failure->retryAfterSeconds, $operation);
            $this->assertNoSecret($failure, $operation);

            return;
        }

        $this->fail($operation.' must fail with '.$reason->value);
    }

    private function assertNoSecret(\Throwable $failure, string $context): void
    {
        $forms = [$failure->getMessage(), $failure->getTraceAsString(), (string) $failure, (string) json_encode($failure->getMessage())];

        for ($previous = $failure->getPrevious(); $previous !== null; $previous = $previous->getPrevious()) {
            $forms[] = (string) $previous;
        }

        foreach ($forms as $form) {
            $this->assertStringNotContainsString(self::SECRET, $form, $context);
            $this->assertStringNotContainsString('ck_public', $form, $context);
        }
    }

    private function item(PushResult $result, string $key): PushItemResult
    {
        $item = $result->resultFor($key);
        $this->assertNotNull($item, 'No result for '.$key);

        return $item;
    }

    /**
     * @return array<array-key, float>
     */
    private function stockById(ChannelConnector $connector): array
    {
        $stock = [];

        foreach ($connector->listProducts($this->access(), null, 100)->items as $item) {
            $stock[$item->externalId] = (float) $item->stockQuantity;
        }

        return $stock;
    }

    private function outbound(string $publishKey, string $sku): OutboundProduct
    {
        return new OutboundProduct($publishKey, null, $sku, 'New product', 'Description', 2500, 'HUF', '3');
    }

    private function order(string $id, string $modifiedAt): RemoteOrder
    {
        $time = CarbonImmutable::parse($modifiedAt);

        return new RemoteOrder($id, '#'.$id, 'processing', 'HUF', 1000, 270, 1270, 0, 0, false, $time, $time, [
            new RemoteOrderLine('l1', 'product', '1', 'SKU-1', 'Product 1', '1', 1000, 1270, 2700, 1000, 270, 1270),
        ], ['name' => 'Test Buyer']);
    }
}
