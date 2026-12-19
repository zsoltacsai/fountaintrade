<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsShopify\Tests;

use Carbon\CarbonImmutable;
use Closure;
use FountainTrade\Channels\Contracts\ConnectionAccess;
use FountainTrade\Channels\Contracts\ConnectorFailure;
use FountainTrade\Channels\Contracts\ConnectorFailureReason;
use FountainTrade\Channels\Contracts\ConnectorRegistry;
use FountainTrade\Channels\Contracts\FieldGroup;
use FountainTrade\Channels\Contracts\OutboundImage;
use FountainTrade\Channels\Contracts\OutboundPrice;
use FountainTrade\Channels\Contracts\OutboundProduct;
use FountainTrade\Channels\Contracts\OutboundStock;
use FountainTrade\Channels\Contracts\OutboundTarget;
use FountainTrade\Channels\Contracts\PriceBasis;
use FountainTrade\Channels\Contracts\PushItemResult;
use FountainTrade\Channels\Contracts\PushResult;
use FountainTrade\Channels\Contracts\PushStatus;
use FountainTrade\ChannelsShopify\Http\ShopifyClient;
use FountainTrade\ChannelsShopify\ShopifyConnector;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Tests\TestCase;

final class ShopifyConnectorTest extends TestCase
{
    private const string TOKEN = 'shpat_canary_0123456789abcdef';

    private const string VARIANT = 'gid://shopify/ProductVariant/101';

    private const string PRODUCT = 'gid://shopify/Product/55';

    private const string ITEM = 'gid://shopify/InventoryItem/9001';

    private const string LOCATION = 'gid://shopify/Location/3';

    private Factory $http;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('channels-shopify', ['api_version' => '2025-10']);
        $this->http = new Factory;
    }

    /**
     * @param  array<string, array<string, mixed>|Closure>  $handlers
     */
    private function connector(array $handlers): ShopifyConnector
    {
        $this->http = new Factory;
        $this->http->fake(function (Request $request) use ($handlers) {
            $query = (string) ($request->data()['query'] ?? '');

            foreach ($handlers as $needle => $handler) {
                if (str_contains($query, $needle)) {
                    $body = $handler instanceof Closure ? $handler($request) : ['data' => $handler];

                    return $body instanceof PromiseInterface ? $body : $this->http->response($body);
                }
            }

            return $this->http->response(['data' => []]);
        });

        return new ShopifyConnector(new ShopifyClient($this->http));
    }

    private function access(string $host = 'demo-shop.myshopify.com', bool $withLocation = false): ConnectionAccess
    {
        $credentials = ['access_token' => self::TOKEN];

        if ($withLocation) {
            $credentials['location_id'] = self::LOCATION;
        }

        return new ConnectionAccess(new OutboundTarget('https://'.$host, $host, '93.184.216.34'), $credentials);
    }

    /**
     * @return list<array{query: string, variables: array<string, mixed>}>
     */
    private function calls(string $needle = ''): array
    {
        $calls = [];

        foreach ($this->http->recorded()->all() as [$request]) {
            $query = (string) ($request->data()['query'] ?? '');

            if ($needle === '' || str_contains($query, $needle)) {
                $calls[] = ['query' => $query, 'variables' => (array) ($request->data()['variables'] ?? [])];
            }
        }

        return $calls;
    }

    private function item(PushResult $result, string $key): PushItemResult
    {
        return $result->resultFor($key) ?? $this->fail('No result for '.$key);
    }

    /**
     * @return array<string, mixed>
     */
    private function variantNode(string $id = self::VARIANT, bool $tracked = true): array
    {
        return ['id' => $id, 'product' => ['id' => self::PRODUCT], 'inventoryItem' => ['id' => self::ITEM, 'tracked' => $tracked]];
    }

    private function product(string $key = 'key-1', ?int $price = 12900, ?string $stock = '4', bool $draft = true, ?OutboundImage $image = null): OutboundProduct
    {
        return new OutboundProduct($key, null, 'SKU-1', 'Oak chair', 'Solid <b>oak</b>', $price, 'EUR', $stock, $draft, $image);
    }

    public function test_the_connector_is_registered_flag_gated_and_describes_a_polling_store_priced_channel(): void
    {
        $connector = $this->connector([]);
        $capabilities = $connector->capabilities();

        $this->assertInstanceOf(ShopifyConnector::class, $this->app->make(ConnectorRegistry::class)->get('shopify'));
        $this->assertSame('channels.shopify', $connector->featureFlag());
        $this->assertFalse($capabilities->supportsWebhooks);
        $this->assertSame(PriceBasis::StoreDeclared, $capabilities->priceBasis);
        $this->assertTrue($capabilities->integerStock);
        $this->assertTrue($capabilities->storesMetadata);
        $this->assertTrue($capabilities->supports(FieldGroup::Stock) && $capabilities->supports(FieldGroup::Price) && $capabilities->supports(FieldGroup::Product));
        $this->assertSame(['access_token'], $capabilities->credentialFields);
    }

    public function test_verify_reads_the_shop_over_graphql_with_the_token_header(): void
    {
        $connector = $this->connector(['shop {' => ['shop' => ['name' => 'Demo Shop', 'url' => 'https://demo-shop.myshopify.com', 'currencyCode' => 'EUR', 'taxesIncluded' => true]]]);

        $profile = $connector->verify($this->access());

        $this->assertSame('Demo Shop', $profile->name);
        $this->assertSame('EUR', $profile->currencyCode);
        $this->assertTrue($profile->pricesIncludeTax);
        $this->assertSame('2025-10', $profile->platformVersion);
        $request = $this->http->recorded()->all()[0][0];
        $this->assertSame('https://demo-shop.myshopify.com/admin/api/2025-10/graphql.json', $request->url());
        $this->assertSame(self::TOKEN, $request->header('X-Shopify-Access-Token')[0]);
        $this->assertSame('POST', $request->method());
    }

    public function test_a_host_outside_myshopify_never_receives_the_token(): void
    {
        $connector = $this->connector([]);

        foreach (['evil.example.com', 'myshopify.com', 'demo.myshopify.com.evil.io'] as $host) {
            try {
                $connector->verify($this->access($host));
                $this->fail('The call did not fail for '.$host);
            } catch (ConnectorFailure $failure) {
                $this->assertSame(ConnectorFailureReason::BlockedAddress, $failure->reason);
            }
        }

        $this->assertSame([], $this->http->recorded()->all());
    }

    public function test_listing_maps_variants_with_minor_prices_stock_and_the_publish_key(): void
    {
        $connector = $this->connector(['productVariants(first' => [
            'shop' => ['currencyCode' => 'EUR'],
            'productVariants' => [
                'nodes' => [
                    ['id' => self::VARIANT, 'sku' => 'SKU-1', 'barcode' => '5901234123457', 'price' => '129.50', 'inventoryQuantity' => 4, 'title' => 'Default Title', 'inventoryItem' => ['tracked' => true], 'product' => ['id' => self::PRODUCT, 'title' => 'Oak chair', 'metafield' => ['value' => 'key-1']]],
                    ['id' => 'gid://shopify/ProductVariant/102', 'sku' => '', 'barcode' => null, 'price' => '10.00', 'inventoryQuantity' => 0, 'title' => 'Red', 'inventoryItem' => ['tracked' => false], 'product' => ['id' => self::PRODUCT, 'title' => 'Oak chair', 'metafield' => null]],
                ],
                'pageInfo' => ['hasNextPage' => true, 'endCursor' => 'cursor-2'],
            ],
        ]]);

        $page = $connector->listProducts($this->access(), 'cursor-1', 50);

        $this->assertSame('cursor-2', $page->nextCursor);
        $this->assertSame(['first' => 50, 'after' => 'cursor-1'], $this->calls('productVariants(first')[0]['variables']);
        $first = $page->items[0];
        $this->assertSame([self::VARIANT, self::PRODUCT, 'SKU-1', 'Oak chair', true, '4', 12950, '5901234123457', 'key-1'], [$first->externalId, $first->externalParentId, $first->sku, $first->name, $first->stockManaged, $first->stockQuantity, $first->priceMinor, $first->barcode, $first->publishKey]);
        $second = $page->items[1];
        $this->assertSame(['Oak chair - Red', false, null, null, null], [$second->name, $second->stockManaged, $second->stockQuantity, $second->sku, $second->publishKey]);
    }

    public function test_a_malformed_listing_is_an_invalid_response(): void
    {
        $connector = $this->connector(['productVariants(first' => ['shop' => ['currencyCode' => 'EUR'], 'productVariants' => ['nodes' => [['id' => 'bad', 'product' => []]], 'pageInfo' => []]]]);

        $this->expectException(ConnectorFailure::class);

        $connector->listProducts($this->access(), null, 10);
    }

    public function test_stock_is_set_at_the_default_location_with_a_per_item_result(): void
    {
        $other = 'gid://shopify/ProductVariant/102';
        $connector = $this->connector([
            'nodes(ids' => ['nodes' => [$this->variantNode(), $this->variantNode($other, false), null]],
            'locations(first' => ['locations' => ['nodes' => [['id' => self::LOCATION]]]],
            'inventorySetQuantities' => ['inventorySetQuantities' => ['userErrors' => []]],
        ]);

        $result = $connector->pushStock($this->access(), [
            new OutboundStock(self::VARIANT, '7'),
            new OutboundStock($other, '1'),
            new OutboundStock('gid://shopify/ProductVariant/103', '1'),
            new OutboundStock('not-a-gid', '1'),
            new OutboundStock('gid://shopify/ProductVariant/104', '-3'),
        ]);

        $this->assertSame(PushStatus::Ok, $this->item($result, self::VARIANT)->status);
        $this->assertSame('stock_not_tracked', $this->item($result, $other)->errorCode);
        $this->assertSame('remote_missing', $this->item($result, 'gid://shopify/ProductVariant/103')->errorCode);
        $this->assertSame('invalid_external_id', $this->item($result, 'not-a-gid')->errorCode);
        $this->assertSame('invalid_quantity', $this->item($result, 'gid://shopify/ProductVariant/104')->errorCode);
        $input = $this->calls('inventorySetQuantities')[0]['variables']['input'];
        $this->assertSame('available', $input['name']);
        $this->assertTrue($input['ignoreCompareQuantity']);
        $this->assertSame([['inventoryItemId' => self::ITEM, 'locationId' => self::LOCATION, 'quantity' => 7]], $input['quantities']);
    }

    public function test_a_configured_location_skips_the_location_lookup_and_item_errors_map_by_index(): void
    {
        $connector = $this->connector([
            'nodes(ids' => ['nodes' => [$this->variantNode()]],
            'inventorySetQuantities' => ['inventorySetQuantities' => ['userErrors' => [['field' => ['input', 'quantities', '0', 'quantity'], 'message' => 'bad', 'code' => 'INVALID_QUANTITY_TOO_HIGH']]]],
        ]);

        $result = $connector->pushStock($this->access(withLocation: true), [new OutboundStock(self::VARIANT, '99')]);

        $this->assertSame('invalid_quantity_too_high', $this->item($result, self::VARIANT)->errorCode);
        $this->assertSame([], $this->calls('locations(first'));
    }

    public function test_prices_are_grouped_by_product_and_errors_map_by_variant_index(): void
    {
        $second = 'gid://shopify/ProductVariant/102';
        $connector = $this->connector([
            'nodes(ids' => ['nodes' => [$this->variantNode(), $this->variantNode($second)]],
            'productVariantsBulkUpdate' => ['productVariantsBulkUpdate' => ['userErrors' => [['field' => ['variants', '1', 'price'], 'message' => 'bad', 'code' => 'INVALID']]]],
        ]);

        $result = $connector->pushPrices($this->access(), [
            new OutboundPrice(self::VARIANT, 12950, 'EUR', PriceBasis::StoreDeclared),
            new OutboundPrice($second, 500, 'EUR', PriceBasis::StoreDeclared),
            new OutboundPrice('gid://shopify/ProductVariant/103', 0, 'EUR', PriceBasis::StoreDeclared),
        ]);

        $this->assertSame(PushStatus::Ok, $this->item($result, self::VARIANT)->status);
        $this->assertSame('invalid', $this->item($result, $second)->errorCode);
        $this->assertSame('invalid_price', $this->item($result, 'gid://shopify/ProductVariant/103')->errorCode);
        $calls = $this->calls('productVariantsBulkUpdate');
        $this->assertCount(1, $calls);
        $this->assertSame(self::PRODUCT, $calls[0]['variables']['productId']);
        $this->assertSame([['id' => self::VARIANT, 'price' => '129.50'], ['id' => $second, 'price' => '5.00']], $calls[0]['variables']['variants']);
    }

    public function test_a_new_product_is_created_as_a_draft_with_the_publish_key_and_its_stock(): void
    {
        $image = new OutboundImage('https://cdn.example.com/i/1.webp', CarbonImmutable::now()->addHour(), 'v1');
        $connector = $this->connector([
            'productVariants(first: 5' => ['productVariants' => ['nodes' => []]],
            'locations(first' => ['locations' => ['nodes' => [['id' => self::LOCATION]]]],
            'productSet' => ['productSet' => ['product' => ['id' => self::PRODUCT, 'variants' => ['nodes' => [['id' => self::VARIANT]]]], 'userErrors' => []]],
        ]);

        $result = $this->item($connector->upsertProducts($this->access(), [$this->product(image: $image)]), 'key-1');

        $this->assertSame(PushStatus::Ok, $result->status);
        $this->assertSame(self::VARIANT, $result->externalId);
        $this->assertSame('sku:"SKU-1"', $this->calls('productVariants(first: 5')[0]['variables']['query']);
        $input = $this->calls('productSet')[0]['variables']['input'];
        $this->assertSame('DRAFT', $input['status']);
        $this->assertSame('Oak chair', $input['title']);
        $this->assertSame('<p>Solid oak</p>', $input['descriptionHtml']);
        $this->assertSame([['namespace' => 'fountaintrade', 'key' => 'publish_key', 'type' => 'single_line_text_field', 'value' => 'key-1']], $input['metafields']);
        $this->assertSame('SKU-1', $input['variants'][0]['sku']);
        $this->assertSame('129.00', $input['variants'][0]['price']);
        $this->assertSame([['locationId' => self::LOCATION, 'name' => 'available', 'quantity' => 4]], $input['variants'][0]['inventoryQuantities']);
        $this->assertSame([['originalSource' => 'https://cdn.example.com/i/1.webp', 'contentType' => 'IMAGE']], $input['files']);
    }

    public function test_a_live_request_is_refused_without_any_call_unless_the_platform_allows_it(): void
    {
        $connector = $this->connector([]);

        $result = $this->item($connector->upsertProducts($this->access(), [$this->product(draft: false)]), 'key-1');

        $this->assertSame(PushStatus::Rejected, $result->status);
        $this->assertSame('live_publish_not_allowed', $result->errorCode);
        $this->assertSame([], $this->http->recorded()->all());
    }

    public function test_an_owner_approved_switch_lets_a_live_request_create_an_active_product(): void
    {
        config()->set('channels-shopify.live_publish', true);
        $connector = $this->connector([
            'productVariants(first: 5' => ['productVariants' => ['nodes' => []]],
            'locations(first' => ['locations' => ['nodes' => [['id' => self::LOCATION]]]],
            'productSet' => ['productSet' => ['product' => ['id' => self::PRODUCT, 'variants' => ['nodes' => [['id' => self::VARIANT]]]], 'userErrors' => []]],
        ]);

        $connector->upsertProducts($this->access(), [$this->product(draft: false)]);

        $this->assertSame('ACTIVE', $this->calls('productSet')[0]['variables']['input']['status']);
    }

    public function test_a_product_with_our_publish_key_is_updated_in_place_not_duplicated(): void
    {
        $connector = $this->connector([
            'productVariants(first: 5' => ['productVariants' => ['nodes' => [['id' => self::VARIANT, 'sku' => 'SKU-1', 'product' => ['id' => self::PRODUCT, 'metafield' => ['value' => 'key-1']], 'inventoryItem' => ['id' => self::ITEM]]]]],
            'locations(first' => ['locations' => ['nodes' => [['id' => self::LOCATION]]]],
            'productUpdate' => ['productUpdate' => ['userErrors' => []]],
            'productVariantsBulkUpdate' => ['productVariantsBulkUpdate' => ['userErrors' => []]],
            'inventorySetQuantities' => ['inventorySetQuantities' => ['userErrors' => []]],
        ]);

        $result = $this->item($connector->upsertProducts($this->access(), [$this->product()]), 'key-1');

        $this->assertSame(PushStatus::Ok, $result->status);
        $this->assertSame(self::VARIANT, $result->externalId);
        $this->assertSame([], $this->calls('productSet'));
        $this->assertSame(['id' => self::PRODUCT, 'title' => 'Oak chair', 'descriptionHtml' => '<p>Solid oak</p>'], $this->calls('productUpdate')[0]['variables']['product']);
        $this->assertArrayNotHasKey('status', $this->calls('productUpdate')[0]['variables']['product']);
        $this->assertSame([['id' => self::VARIANT, 'price' => '129.00']], $this->calls('productVariantsBulkUpdate')[0]['variables']['variants']);
        $this->assertSame(4, $this->calls('inventorySetQuantities')[0]['variables']['input']['quantities'][0]['quantity']);
    }

    public function test_a_sku_held_by_a_product_without_our_key_is_reported_and_nothing_is_written(): void
    {
        $connector = $this->connector([
            'productVariants(first: 5' => ['productVariants' => ['nodes' => [
                ['id' => self::VARIANT, 'sku' => 'SKU-1', 'product' => ['id' => self::PRODUCT, 'metafield' => null], 'inventoryItem' => ['id' => self::ITEM]],
                ['id' => 'gid://shopify/ProductVariant/200', 'sku' => 'SKU-10', 'product' => ['id' => 'gid://shopify/Product/9', 'metafield' => null], 'inventoryItem' => ['id' => self::ITEM]],
            ]]],
        ]);

        $result = $this->item($connector->upsertProducts($this->access(), [$this->product()]), 'key-1');

        $this->assertSame('sku_taken', $result->errorCode);
        $this->assertSame([], $this->calls('productSet'));
        $this->assertSame([], $this->calls('productUpdate'));
    }

    public function test_two_variants_with_the_same_sku_are_ambiguous(): void
    {
        $node = ['id' => self::VARIANT, 'sku' => 'SKU-1', 'product' => ['id' => self::PRODUCT, 'metafield' => ['value' => 'key-1']], 'inventoryItem' => ['id' => self::ITEM]];
        $connector = $this->connector(['productVariants(first: 5' => ['productVariants' => ['nodes' => [$node, [...$node, 'id' => 'gid://shopify/ProductVariant/102']]]]]);

        $this->assertSame('sku_ambiguous', $this->item($connector->upsertProducts($this->access(), [$this->product()]), 'key-1')->errorCode);
    }

    public function test_invalid_products_are_rejected_without_a_call(): void
    {
        $connector = $this->connector([]);

        foreach ([$this->product(price: null), $this->product(price: 0), $this->product(stock: '1.5')] as $product) {
            $this->assertSame('invalid_product', $this->item($connector->upsertProducts($this->access(), [$product]), 'key-1')->errorCode);
        }

        $this->assertSame([], $this->http->recorded()->all());
    }

    public function test_the_stores_user_errors_on_create_become_a_rejected_item(): void
    {
        $connector = $this->connector([
            'productVariants(first: 5' => ['productVariants' => ['nodes' => []]],
            'locations(first' => ['locations' => ['nodes' => [['id' => self::LOCATION]]]],
            'productSet' => ['productSet' => ['product' => null, 'userErrors' => [['field' => ['input', 'title'], 'message' => 'bad', 'code' => 'INVALID_INPUT']]]],
        ]);

        $this->assertSame('invalid_input', $this->item($connector->upsertProducts($this->access(), [$this->product()]), 'key-1')->errorCode);
    }

    public function test_http_and_graphql_failures_map_to_connector_failures_without_secrets(): void
    {
        $cases = [
            [401, [], ConnectorFailureReason::Unauthorized],
            [403, [], ConnectorFailureReason::Forbidden],
            [404, [], ConnectorFailureReason::NotFound],
            [423, [], ConnectorFailureReason::Unavailable],
            [429, ['Retry-After' => '3'], ConnectorFailureReason::RateLimited],
            [503, [], ConnectorFailureReason::Unavailable],
        ];

        foreach ($cases as [$status, $headers, $reason]) {
            $connector = $this->connector(['shop {' => fn () => $this->http->response('nope '.self::TOKEN, $status, $headers)]);

            try {
                $connector->verify($this->access());
                $this->fail('No failure for '.$status);
            } catch (ConnectorFailure $failure) {
                $this->assertSame($reason, $failure->reason);
                $this->assertStringNotContainsString(self::TOKEN, $failure->getMessage());
            }
        }

        $throttled = $this->connector(['shop {' => fn () => $this->http->response(['errors' => [['message' => 'Throttled', 'extensions' => ['code' => 'THROTTLED']]]])]);

        try {
            $throttled->verify($this->access());
            $this->fail('No throttle failure');
        } catch (ConnectorFailure $failure) {
            $this->assertSame(ConnectorFailureReason::RateLimited, $failure->reason);
            $this->assertSame(2, $failure->retryAfterSeconds);
        }
    }

    public function test_orders_and_webhooks_are_not_supported_yet(): void
    {
        $connector = $this->connector([]);

        $this->assertNull($connector->fetchOrder($this->access(), '1'));
        $this->assertSame([], $connector->listOrdersModifiedSince($this->access(), CarbonImmutable::parse('2026-01-01'), null, 10)->items);
        $this->assertSame([], $connector->registerWebhooks($this->access(), 'https://app.example/hooks', 'secret'));
        $this->assertNull($connector->verifyWebhook('{}', [], ['secret']));
        $this->assertSame([], $this->http->recorded()->all());
    }
}
