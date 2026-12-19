<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsPrestaShop\Tests;

use Carbon\CarbonImmutable;
use Closure;
use FountainTrade\Channels\Contracts\ConnectionAccess;
use FountainTrade\Channels\Contracts\ConnectorFailure;
use FountainTrade\Channels\Contracts\ConnectorFailureReason;
use FountainTrade\Channels\Contracts\ConnectorRegistry;
use FountainTrade\Channels\Contracts\FieldGroup;
use FountainTrade\Channels\Contracts\OutboundPrice;
use FountainTrade\Channels\Contracts\OutboundProduct;
use FountainTrade\Channels\Contracts\OutboundStock;
use FountainTrade\Channels\Contracts\OutboundTarget;
use FountainTrade\Channels\Contracts\PriceBasis;
use FountainTrade\Channels\Contracts\PushItemResult;
use FountainTrade\Channels\Contracts\PushResult;
use FountainTrade\Channels\Contracts\PushStatus;
use FountainTrade\ChannelsPrestaShop\Http\PrestaShopClient;
use FountainTrade\ChannelsPrestaShop\PrestaShopConnector;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use SimpleXMLElement;
use Tests\TestCase;

final class PrestaShopConnectorTest extends TestCase
{
    private const string KEY = 'WSKEYCANARY0123456789ABCDEF012345';

    private const string PRODUCT_XML = '<prestashop><product><id>7</id><reference>SKU-1</reference><price>10.000000</price><manufacturer_name>Acme</manufacturer_name><quantity>3</quantity><name><language id="1">Chair</language></name><description><language id="1"/></description></product></prestashop>';

    private const string BLANK_XML = '<prestashop><product><id/><manufacturer_name/><quantity/><reference/><supplier_reference/><price/><active/><state/><id_category_default/><minimal_quantity/><available_for_order/><show_price/><name><language id="1"/></name><link_rewrite><language id="1"/></link_rewrite><description><language id="1"/></description><associations><categories><category><id/></category></categories></associations></product></prestashop>';

    private const string STOCK_XML = '<prestashop><stock_available><id>55</id><id_product>7</id_product><id_product_attribute>0</id_product_attribute><quantity>3</quantity><depends_on_stock>0</depends_on_stock></stock_available></prestashop>';

    private const array SETTINGS = ['configurations' => [['name' => 'PS_SHOP_NAME', 'value' => 'Demo Shop'], ['name' => 'PS_CURRENCY_DEFAULT', 'value' => '1'], ['name' => 'PS_LANG_DEFAULT', 'value' => '1'], ['name' => 'PS_HOME_CATEGORY', 'value' => '2']]];

    private Factory $http;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('channels-prestashop', ['live_publish' => false]);
        $this->http = new Factory;
    }

    /**
     * @param  array<string, array<string, mixed>|string|Closure>  $routes  "METHOD needle" => body
     */
    private function connector(array $routes): PrestaShopConnector
    {
        $this->http = new Factory;
        $this->http->fake(function (Request $request) use ($routes) {
            foreach ($routes as $route => $body) {
                [$method, $needle] = explode(' ', $route, 2);

                if ($request->method() === $method && str_contains(urldecode($request->url()), $needle)) {
                    $response = $body instanceof Closure ? $body($request) : $body;

                    if (is_string($response) || is_array($response)) {
                        return $this->http->response($response, 200, ['PSWS-Version' => '8.1.7']);
                    }

                    return $response;
                }
            }

            return $this->http->response('', 404);
        });

        return new PrestaShopConnector(new PrestaShopClient($this->http));
    }

    private function access(): ConnectionAccess
    {
        return new ConnectionAccess(new OutboundTarget('https://shop.example.com', 'shop.example.com', '93.184.216.34'), ['api_key' => self::KEY]);
    }

    /**
     * @return list<Request>
     */
    private function sent(string $method, string $needle = ''): array
    {
        return array_values(array_filter(
            array_map(static fn (array $pair): Request => $pair[0], $this->http->recorded()->all()),
            static fn (Request $request): bool => $request->method() === $method && str_contains(urldecode($request->url()), $needle),
        ));
    }

    private function xmlOf(Request $request): SimpleXMLElement
    {
        return new SimpleXMLElement($request->body());
    }

    private function item(PushResult $result, string $key): PushItemResult
    {
        return $result->resultFor($key) ?? $this->fail('No result for '.$key);
    }

    private function product(string $key = 'key-1', ?int $price = 12900, ?string $stock = '4', bool $draft = true): OutboundProduct
    {
        return new OutboundProduct($key, null, 'SKU-1', 'Oak chair', 'Solid <b>oak</b> & more', $price, 'EUR', $stock, $draft);
    }

    /**
     * @return array<string, array<string, mixed>|string|Closure>
     */
    private function createRoutes(): array
    {
        return [
            'GET /api/products?filter' => ['products' => []],
            'GET /api/configurations' => self::SETTINGS,
            'GET /api/products?schema=blank' => self::BLANK_XML,
            'POST /api/products' => '<prestashop><product><id>88</id></product></prestashop>',
            'GET /api/stock_availables?' => ['stock_availables' => [['id' => 55, 'id_product' => 88]]],
            'GET /api/stock_availables/55' => self::STOCK_XML,
            'PUT /api/stock_availables/55' => self::STOCK_XML,
        ];
    }

    public function test_the_connector_is_registered_flag_gated_and_describes_a_net_priced_polling_channel(): void
    {
        $connector = $this->connector([]);
        $capabilities = $connector->capabilities();

        $this->assertInstanceOf(PrestaShopConnector::class, $this->app->make(ConnectorRegistry::class)->get('prestashop'));
        $this->assertSame('channels.prestashop', $connector->featureFlag());
        $this->assertFalse($capabilities->supportsWebhooks);
        $this->assertSame(PriceBasis::Net, $capabilities->priceBasis);
        $this->assertTrue($capabilities->integerStock && $capabilities->storesMetadata);
        $this->assertTrue($capabilities->supports(FieldGroup::Stock) && $capabilities->supports(FieldGroup::Price) && $capabilities->supports(FieldGroup::Product));
        $this->assertSame(['api_key'], $capabilities->credentialFields);
    }

    public function test_verify_reads_the_shop_settings_with_basic_auth_and_json_output(): void
    {
        $connector = $this->connector(['GET /api/configurations' => self::SETTINGS, 'GET /api/currencies/1' => ['currency' => ['iso_code' => 'HUF']]]);

        $profile = $connector->verify($this->access());

        $this->assertSame('Demo Shop', $profile->name);
        $this->assertSame('HUF', $profile->currencyCode);
        $this->assertFalse($profile->pricesIncludeTax);
        $this->assertSame('8.1.7', $profile->platformVersion);
        $request = $this->sent('GET', '/api/configurations')[0];
        $this->assertSame('Basic '.base64_encode(self::KEY.':'), $request->header('Authorization')[0]);
        $this->assertStringContainsString('output_format=JSON', $request->url());
    }

    public function test_an_old_prestashop_is_unsupported(): void
    {
        $connector = $this->connector(['GET /api/configurations' => fn () => $this->http->response(self::SETTINGS, 200, ['PSWS-Version' => '1.6.1.24'])]);

        try {
            $connector->verify($this->access());
            $this->fail('No failure.');
        } catch (ConnectorFailure $failure) {
            $this->assertSame(ConnectorFailureReason::UnsupportedVersion, $failure->reason);
        }
    }

    public function test_listing_maps_products_with_net_minor_prices_stock_and_the_publish_key(): void
    {
        $connector = $this->connector([
            'GET /api/configurations' => self::SETTINGS,
            'GET /api/currencies/1' => ['currency' => ['iso_code' => 'EUR']],
            'GET /api/products?' => ['products' => [
                ['id' => 7, 'reference' => 'SKU-1', 'ean13' => '5901234123457', 'price' => '129.500000', 'name' => [['id' => '1', 'value' => 'Oak chair']], 'supplier_reference' => 'key-1'],
                ['id' => 8, 'reference' => '', 'ean13' => '', 'price' => '10.000000', 'name' => 'Plain', 'supplier_reference' => ''],
            ]],
            'GET /api/stock_availables?' => ['stock_availables' => [['id_product' => 7, 'quantity' => '4'], ['id_product' => 8, 'quantity' => '-2']]],
        ]);

        $page = $connector->listProducts($this->access(), '10', 2);

        $this->assertSame('12', $page->nextCursor);
        $this->assertStringContainsString('limit=10,2', urldecode($this->sent('GET', '/api/products?')[0]->url()));
        $first = $page->items[0];
        $this->assertSame(['7', 'SKU-1', 'Oak chair', true, '4', 12950, '5901234123457', 'key-1'], [$first->externalId, $first->sku, $first->name, $first->stockManaged, $first->stockQuantity, $first->priceMinor, $first->barcode, $first->publishKey]);
        $second = $page->items[1];
        $this->assertSame([null, 'Plain', '0', null, null], [$second->sku, $second->name, $second->stockQuantity, $second->barcode, $second->publishKey]);
    }

    public function test_an_empty_catalogue_is_an_empty_page_without_a_next_cursor(): void
    {
        $connector = $this->connector(['GET /api/configurations' => self::SETTINGS, 'GET /api/currencies/1' => ['currency' => ['iso_code' => 'EUR']], 'GET /api/products?' => []]);

        $page = $connector->listProducts($this->access(), null, 10);

        $this->assertSame([], $page->items);
        $this->assertNull($page->nextCursor);
    }

    public function test_stock_is_written_to_the_stock_row_with_a_per_item_result(): void
    {
        $connector = $this->connector([
            'GET /api/stock_availables?' => ['stock_availables' => [['id' => 55, 'id_product' => 7], ['id' => 56, 'id_product' => 8]]],
            'GET /api/stock_availables/55' => self::STOCK_XML,
            'PUT /api/stock_availables/55' => self::STOCK_XML,
            'GET /api/stock_availables/56' => self::STOCK_XML,
            'PUT /api/stock_availables/56' => fn () => $this->http->response('<prestashop><errors><error><code><![CDATA[42]]></code><message><![CDATA[bad]]></message></error></errors></prestashop>', 400),
        ]);

        $result = $connector->pushStock($this->access(), [
            new OutboundStock('7', '9'),
            new OutboundStock('8', '1'),
            new OutboundStock('9', '1'),
            new OutboundStock('abc', '1'),
            new OutboundStock('7x', '-1'),
        ]);

        $this->assertSame(PushStatus::Ok, $this->item($result, '7')->status);
        $this->assertSame('ps_error_42', $this->item($result, '8')->errorCode);
        $this->assertSame('remote_missing', $this->item($result, '9')->errorCode);
        $this->assertSame('invalid_external_id', $this->item($result, 'abc')->errorCode);
        $this->assertSame('invalid_external_id', $this->item($result, '7x')->errorCode);
        $this->assertSame('9', (string) $this->xmlOf($this->sent('PUT', '/api/stock_availables/55')[0])->stock_available->quantity);
        $this->assertSame('application/xml', $this->sent('PUT', '/api/stock_availables/55')[0]->header('Content-Type')[0]);
    }

    public function test_a_net_price_is_written_without_the_read_only_fields_and_a_gross_one_is_refused(): void
    {
        $connector = $this->connector(['GET /api/products/7' => self::PRODUCT_XML, 'PUT /api/products/7' => self::PRODUCT_XML]);

        $result = $connector->pushPrices($this->access(), [
            new OutboundPrice('7', 12900, 'EUR', PriceBasis::Net),
            new OutboundPrice('8', 12900, 'EUR', PriceBasis::Gross),
            new OutboundPrice('9', 0, 'EUR', PriceBasis::Net),
        ]);

        $this->assertSame(PushStatus::Ok, $this->item($result, '7')->status);
        $this->assertSame('invalid_price', $this->item($result, '8')->errorCode);
        $this->assertSame('invalid_price', $this->item($result, '9')->errorCode);
        $product = $this->xmlOf($this->sent('PUT', '/api/products/7')[0])->product;
        $this->assertSame('129.00', (string) $product->price);
        $this->assertFalse(isset($product->manufacturer_name) || isset($product->quantity));
        $this->assertSame('Chair', (string) $product->name->language);
    }

    public function test_a_new_product_is_created_inactive_with_the_publish_key_category_and_stock(): void
    {
        $connector = $this->connector($this->createRoutes());

        $result = $this->item($connector->upsertProducts($this->access(), [$this->product()]), 'key-1');

        $this->assertSame(PushStatus::Ok, $result->status);
        $this->assertSame('88', $result->externalId);
        $this->assertStringContainsString('filter[reference]=[SKU-1]', urldecode($this->sent('GET', '/api/products?filter')[0]->url()));
        $product = $this->xmlOf($this->sent('POST', '/api/products')[0])->product;
        $this->assertSame('0', (string) $product->active);
        $this->assertSame('SKU-1', (string) $product->reference);
        $this->assertSame('key-1', (string) $product->supplier_reference);
        $this->assertSame('129.00', (string) $product->price);
        $this->assertSame('Oak chair', (string) $product->name->language);
        $this->assertSame('1', (string) $product->name->language['id']);
        $this->assertSame('oak-chair', (string) $product->link_rewrite->language);
        $this->assertSame('2', (string) $product->id_category_default);
        $this->assertSame('2', (string) $product->associations->categories->category->id);
        $this->assertSame('<p>Solid oak &amp; more</p>', (string) $product->description->language);
        $this->assertFalse(isset($product->manufacturer_name) || isset($product->quantity));
        $this->assertSame('4', (string) $this->xmlOf($this->sent('PUT', '/api/stock_availables/55')[0])->stock_available->quantity);
    }

    public function test_a_live_request_is_refused_without_any_call_unless_the_platform_allows_it(): void
    {
        $connector = $this->connector($this->createRoutes());

        $result = $this->item($connector->upsertProducts($this->access(), [$this->product(draft: false)]), 'key-1');

        $this->assertSame('live_publish_not_allowed', $result->errorCode);
        $this->assertSame([], $this->http->recorded()->all());
    }

    public function test_an_owner_approved_switch_lets_a_live_request_create_an_active_product(): void
    {
        config()->set('channels-prestashop.live_publish', true);
        $connector = $this->connector($this->createRoutes());

        $connector->upsertProducts($this->access(), [$this->product(draft: false)]);

        $this->assertSame('1', (string) $this->xmlOf($this->sent('POST', '/api/products')[0])->product->active);
    }

    public function test_a_product_with_our_publish_key_is_updated_in_place_not_duplicated(): void
    {
        $connector = $this->connector([
            'GET /api/products?filter' => ['products' => [['id' => 7, 'reference' => 'SKU-1', 'supplier_reference' => 'key-1']]],
            'GET /api/configurations' => self::SETTINGS,
            'GET /api/products/7' => self::PRODUCT_XML,
            'PUT /api/products/7' => self::PRODUCT_XML,
            'GET /api/stock_availables?' => ['stock_availables' => [['id' => 55, 'id_product' => 7]]],
            'GET /api/stock_availables/55' => self::STOCK_XML,
            'PUT /api/stock_availables/55' => self::STOCK_XML,
        ]);

        $result = $this->item($connector->upsertProducts($this->access(), [$this->product()]), 'key-1');

        $this->assertSame(PushStatus::Ok, $result->status);
        $this->assertSame('7', $result->externalId);
        $this->assertSame([], $this->sent('POST'));
        $product = $this->xmlOf($this->sent('PUT', '/api/products/7')[0])->product;
        $this->assertSame('129.00', (string) $product->price);
        $this->assertSame('Oak chair', (string) $product->name->language);
        $this->assertFalse(isset($product->manufacturer_name));
    }

    public function test_a_sku_held_by_a_product_without_our_key_is_reported_and_nothing_is_written(): void
    {
        $connector = $this->connector(['GET /api/products?filter' => ['products' => [['id' => 7, 'reference' => 'SKU-1', 'supplier_reference' => ''], ['id' => 9, 'reference' => 'SKU-10', 'supplier_reference' => '']]]]);

        $result = $this->item($connector->upsertProducts($this->access(), [$this->product()]), 'key-1');

        $this->assertSame('sku_taken', $result->errorCode);
        $this->assertSame([], $this->sent('POST'));
        $this->assertSame([], $this->sent('PUT'));
    }

    public function test_two_products_with_the_same_reference_are_ambiguous(): void
    {
        $connector = $this->connector(['GET /api/products?filter' => ['products' => [['id' => 7, 'reference' => 'SKU-1', 'supplier_reference' => 'key-1'], ['id' => 9, 'reference' => 'SKU-1', 'supplier_reference' => 'key-1']]]]);

        $this->assertSame('sku_ambiguous', $this->item($connector->upsertProducts($this->access(), [$this->product()]), 'key-1')->errorCode);
    }

    public function test_invalid_products_are_rejected_without_a_call(): void
    {
        $connector = $this->connector([]);
        $odd = new OutboundProduct('key-1', null, 'SKU|1', 'Oak chair', null, 100, 'EUR', null);

        foreach ([$this->product(price: null), $this->product(price: 0), $this->product(stock: '1.5'), $odd] as $product) {
            $this->assertSame('invalid_product', $this->item($connector->upsertProducts($this->access(), [$product]), 'key-1')->errorCode);
        }

        $this->assertSame([], $this->http->recorded()->all());
    }

    public function test_a_rejected_create_is_a_per_item_result_not_an_exception(): void
    {
        $routes = $this->createRoutes();
        $routes['POST /api/products'] = fn () => $this->http->response('<prestashop><errors><error><code><![CDATA[84]]></code></error></errors></prestashop>', 400);
        $connector = $this->connector($routes);

        $this->assertSame('ps_error_84', $this->item($connector->upsertProducts($this->access(), [$this->product()]), 'key-1')->errorCode);
    }

    public function test_http_failures_map_to_connector_failures_without_the_key(): void
    {
        $cases = [
            [401, ConnectorFailureReason::Unauthorized],
            [403, ConnectorFailureReason::Forbidden],
            [405, ConnectorFailureReason::Forbidden],
            [404, ConnectorFailureReason::NotFound],
            [429, ConnectorFailureReason::RateLimited],
            [503, ConnectorFailureReason::Unavailable],
            [400, ConnectorFailureReason::InvalidResponse],
        ];

        foreach ($cases as [$status, $reason]) {
            $connector = $this->connector(['GET /api/configurations' => fn () => $this->http->response('nope '.self::KEY, $status, ['Retry-After' => '5'])]);

            try {
                $connector->verify($this->access());
                $this->fail('No failure for '.$status);
            } catch (ConnectorFailure $failure) {
                $this->assertSame($reason, $failure->reason);
                $this->assertStringNotContainsString(self::KEY, $failure->getMessage());
            }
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
