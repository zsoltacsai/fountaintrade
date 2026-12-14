<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsWooCommerce\Tests;

use Carbon\CarbonImmutable;
use FountainTrade\Channels\Contracts\ConnectionAccess;
use FountainTrade\Channels\Contracts\ConnectorFailure;
use FountainTrade\Channels\Contracts\ConnectorFailureReason;
use FountainTrade\Channels\Contracts\ConnectorRegistry;
use FountainTrade\Channels\Contracts\InvalidChannelOperation;
use FountainTrade\Channels\Contracts\OutboundStock;
use FountainTrade\Channels\Contracts\OutboundTarget;
use FountainTrade\ChannelsWooCommerce\Http\WooCommerceClient;
use FountainTrade\ChannelsWooCommerce\Tests\Support\Fixtures;
use FountainTrade\ChannelsWooCommerce\WooCommerceConnector;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request as PsrRequest;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class WooCommerceConnectorTest extends TestCase
{
    private const string KEY = 'ck_public-canary';

    private const string SECRET = 'cs_secret-canary-0123456789';

    public function test_the_provider_registers_the_connector_under_its_key(): void
    {
        $connector = $this->app->make(ConnectorRegistry::class)->get('woocommerce');

        $this->assertInstanceOf(WooCommerceConnector::class, $connector);
        $this->assertSame('woocommerce', $connector->key());
        $this->assertSame(['consumer_key', 'consumer_secret'], $connector->capabilities()->credentialFields);
    }

    public function test_verify_reads_the_store_from_the_measured_responses(): void
    {
        $factory = $this->factory([
            '/wp-json/wc/v3/system_status' => Fixtures::response('system_status_environment'),
            '/wp-json/wc/v3/settings/general/woocommerce_currency' => Fixtures::response('settings_general_woocommerce_currency'),
            '/wp-json/wc/v3/settings/tax/woocommerce_prices_include_tax' => Fixtures::response('settings_tax_woocommerce_prices_include_tax'),
        ]);

        $profile = $this->connector($factory)->verify($this->access());

        $this->assertSame('shop.example.test', $profile->name);
        $this->assertSame('HUF', $profile->currencyCode);
        $this->assertTrue($profile->pricesIncludeTax);
        $this->assertSame('11.3.2', $profile->platformVersion);
    }

    public function test_requests_carry_basic_auth_json_and_go_only_to_the_pinned_https_address(): void
    {
        $factory = new Factory;
        $captured = [];
        $factory->fake(function (Request $request, array $options) use (&$captured) {
            $captured[] = [$request, $options];

            return match (true) {
                str_contains($request->url(), 'system_status') => Fixtures::response('system_status_environment'),
                str_contains($request->url(), 'woocommerce_currency') => Fixtures::response('settings_general_woocommerce_currency'),
                default => Fixtures::response('settings_tax_woocommerce_prices_include_tax'),
            };
        });

        (new WooCommerceConnector(new WooCommerceClient($factory)))->verify($this->access());

        $this->assertCount(3, $captured);

        foreach ($captured as [$request, $options]) {
            $this->assertStringStartsWith('https://shop.example.test/wp-json/wc/v3/', $request->url());
            $this->assertTrue($request->hasHeader('Authorization', 'Basic '.base64_encode(self::KEY.':'.self::SECRET)));
            $this->assertTrue($request->hasHeader('Accept', 'application/json'));
            $this->assertSame(['shop.example.test:443:93.184.216.34'], $options['curl'][CURLOPT_RESOLVE]);
            $this->assertFalse($options['allow_redirects']);
            $this->assertTrue($options['verify']);
        }
    }

    public function test_a_store_below_the_supported_version_is_reported(): void
    {
        $status = Fixtures::load('system_status_environment');
        $status['body']['environment']['version'] = '3.4.9';

        $this->expectFailure(ConnectorFailureReason::UnsupportedVersion, fn () => $this->connector($this->factory(['/wp-json/wc/v3/system_status' => Factory::response($status['body'], 200)]))->verify($this->access()));
    }

    public function test_a_garbled_version_is_an_invalid_response(): void
    {
        $this->expectFailure(ConnectorFailureReason::InvalidResponse, fn () => $this->connector($this->factory(['/wp-json/wc/v3/system_status' => Factory::response(['environment' => ['version' => 'x']], 200)]))->verify($this->access()));
    }

    #[DataProvider('measuredErrors')]
    public function test_the_measured_error_responses_map_to_failure_reasons(string $fixture, ConnectorFailureReason $reason): void
    {
        $factory = $this->factory(['/wp-json/wc/v3/system_status' => Fixtures::response($fixture)]);

        $this->expectFailure($reason, fn () => $this->connector($factory)->verify($this->access()));
    }

    /**
     * @return iterable<string, array{string, ConnectorFailureReason}>
     */
    public static function measuredErrors(): iterable
    {
        yield 'no authentication' => ['error_unauthenticated', ConnectorFailureReason::Unauthorized];
        yield 'key without read permission' => ['error_read_permission', ConnectorFailureReason::Unauthorized];
    }

    public function test_listing_products_reads_the_measured_product_and_converts_the_price(): void
    {
        $factory = $this->factory([
            '/wp-json/wc/v3/settings/general/woocommerce_price_num_decimals' => Factory::response(['value' => '0'], 200),
            '/wp-json/wc/v3/products' => Fixtures::response('products_by_sku'),
        ]);

        $page = $this->connector($factory)->listProducts($this->access(), null, 25);

        $this->assertCount(1, $page->items);
        $this->assertSame('10', $page->items[0]->externalId);
        $this->assertSame('SIM-001', $page->items[0]->sku);
        $this->assertTrue($page->items[0]->stockManaged);
        $this->assertSame('8', $page->items[0]->stockQuantity);
        $this->assertSame(1270, $page->items[0]->priceMinor);
        $this->assertNull($page->nextCursor);
    }

    public function test_prices_convert_with_the_store_decimals_and_the_cursor_carries_them(): void
    {
        $row = ['id' => 5, 'type' => 'simple', 'name' => 'Euro item', 'sku' => '', 'manage_stock' => false, 'stock_quantity' => null, 'regular_price' => '12.5'];
        $factory = $this->factory([
            '/wp-json/wc/v3/settings/general/woocommerce_price_num_decimals' => Factory::response(['value' => '2'], 200),
            '/wp-json/wc/v3/products' => Factory::response([$row], 200, ['X-WP-TotalPages' => '3']),
        ]);

        $first = $this->connector($factory)->listProducts($this->access(), null, 1);
        $second = $this->connector($factory)->listProducts($this->access(), $first->nextCursor, 1);

        $this->assertSame(1250, $first->items[0]->priceMinor);
        $this->assertNull($first->items[0]->sku);
        $this->assertFalse($first->items[0]->stockManaged);
        $this->assertNull($first->items[0]->stockQuantity);
        $this->assertSame('2:2', $first->nextCursor);
        $this->assertSame('3:2', $second->nextCursor);
        $factory->assertSentCount(3);
    }

    public function test_a_variable_product_brings_its_variations_with_the_parent_id(): void
    {
        $parent = ['id' => 20, 'type' => 'variable', 'name' => 'Shirt', 'sku' => 'SHIRT', 'manage_stock' => false, 'stock_quantity' => null, 'regular_price' => ''];
        $variation = ['id' => 21, 'name' => 'Shirt M', 'sku' => 'SHIRT-M', 'manage_stock' => true, 'stock_quantity' => 4, 'regular_price' => '2000'];
        $factory = $this->factory([
            '/wp-json/wc/v3/settings/general/woocommerce_price_num_decimals' => Factory::response(['value' => '0'], 200),
            '/wp-json/wc/v3/products/20/variations' => Factory::response([$variation], 200, ['X-WP-TotalPages' => '1']),
            '/wp-json/wc/v3/products' => Factory::response([$parent], 200, ['X-WP-TotalPages' => '1']),
        ]);

        $items = $this->connector($factory)->listProducts($this->access(), null, 10)->items;

        $this->assertSame(['20', '21'], array_map(static fn ($item): string => $item->externalId, $items));
        $this->assertNull($items[0]->externalParentId);
        $this->assertSame('20', $items[1]->externalParentId);
        $this->assertSame('4', $items[1]->stockQuantity);
        $this->assertSame(2000, $items[1]->priceMinor);
    }

    public function test_the_limit_bounds_parents_and_variations_together_and_paging_yields_each_item_once(): void
    {
        $catalogue = [
            10 => 3,
            11 => 0,
            12 => 5,
            13 => 250,
        ];
        $factory = $this->catalogueFactory($catalogue);
        $connector = $this->connector($factory);
        $seen = [];
        $cursor = null;
        $calls = 0;

        do {
            $page = $connector->listProducts($this->access(), $cursor, 4);
            $this->assertLessThanOrEqual(4, count($page->items));

            foreach ($page->items as $item) {
                $seen[] = $item->externalId;
            }

            $cursor = $page->nextCursor;
            $calls++;
        } while ($cursor !== null && $calls < 200);

        $expected = [];

        foreach ($catalogue as $id => $variations) {
            $expected[] = (string) $id;

            for ($n = 1; $n <= $variations; $n++) {
                $expected[] = $id * 1000 + $n.'';
            }
        }

        $this->assertSame($expected, $seen);
        $this->assertSame(count(array_unique($seen)), count($seen));
    }

    public function test_more_variation_pages_than_the_upper_bound_fail_explicitly_instead_of_truncating(): void
    {
        $connector = $this->connector($this->catalogueFactory([7 => 2_500]));

        $this->expectFailure(ConnectorFailureReason::InvalidResponse, function () use ($connector): void {
            $cursor = null;

            do {
                $cursor = $connector->listProducts($this->access(), $cursor, 100)->nextCursor;
            } while ($cursor !== null);
        });
    }

    /**
     * @param  array<int, int>  $catalogue
     */
    private function catalogueFactory(array $catalogue): Factory
    {
        $factory = new Factory;
        $factory->fake(function (Request $request) use ($catalogue) {
            $path = (string) parse_url($request->url(), PHP_URL_PATH);
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
            $perPage = (int) ($query['per_page'] ?? 10);
            $page = (int) ($query['page'] ?? 1);

            if (str_ends_with($path, 'woocommerce_price_num_decimals')) {
                return Factory::response(['value' => '0'], 200);
            }

            if (preg_match('#/products/(\d+)/variations$#', $path, $matches) === 1) {
                $id = (int) $matches[1];
                $all = range(1, $catalogue[$id]);
                $rows = array_map(static fn (int $n): array => ['id' => $id * 1000 + $n, 'name' => 'V', 'sku' => '', 'manage_stock' => false, 'stock_quantity' => null, 'regular_price' => '1'], array_slice($all, ($page - 1) * $perPage, $perPage));

                return Factory::response($rows, 200, ['X-WP-TotalPages' => (string) max(1, (int) ceil(count($all) / $perPage))]);
            }

            $ids = array_keys($catalogue);
            $rows = array_map(static fn (int $id): array => ['id' => $id, 'type' => $catalogue[$id] > 0 ? 'variable' : 'simple', 'name' => 'P', 'sku' => '', 'manage_stock' => false, 'stock_quantity' => null, 'regular_price' => '1'], array_slice($ids, ($page - 1) * $perPage, $perPage));

            return Factory::response($rows, 200, ['X-WP-TotalPages' => (string) max(1, (int) ceil(count($ids) / $perPage))]);
        });

        return $factory;
    }

    #[DataProvider('outOfRangeCursors')]
    public function test_a_cursor_outside_the_documented_bounds_is_refused_without_a_call(string $cursor): void
    {
        $factory = $this->factory([]);

        try {
            $this->connector($factory)->listProducts($this->access(), $cursor, 10);
            $this->fail('An out-of-range cursor was accepted.');
        } catch (InvalidChannelOperation $exception) {
            $this->assertSame('invalid_cursor', $exception->reason);
        }

        $factory->assertNothingSent();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function outOfRangeCursors(): iterable
    {
        yield 'per page above the batch size' => ['1:0:101:0:0:0'];
        yield 'row beyond the page' => ['1:0:10:10:0:0'];
        yield 'variation page above the bound' => ['1:0:10:0:21:0'];
        yield 'variation offset beyond the batch' => ['1:0:10:0:1:100'];
        yield 'zero per page' => ['1:0:0:0:0:0'];
    }

    public function test_a_malformed_cursor_is_refused_without_a_call(): void
    {
        $factory = $this->factory([]);

        try {
            $this->connector($factory)->listProducts($this->access(), 'garbage', 10);
            $this->fail('A malformed cursor was accepted.');
        } catch (InvalidChannelOperation $exception) {
            $this->assertSame('invalid_cursor', $exception->reason);
        }

        $factory->assertNothingSent();
    }

    public function test_a_redirect_a_non_json_body_and_an_oversized_body_are_invalid_responses(): void
    {
        foreach ([
            Factory::response('', 302, ['Location' => 'http://127.0.0.1/']),
            Factory::response('<html>not json</html>', 200),
            Factory::response('"scalar"', 200),
            Factory::response(str_repeat('[', 9_000_000), 200),
        ] as $response) {
            $this->expectFailure(ConnectorFailureReason::InvalidResponse, fn () => $this->connector($this->factory(['/wp-json/wc/v3/system_status' => $response]))->verify($this->access()));
        }
    }

    public function test_a_retry_after_is_passed_on_and_capped(): void
    {
        foreach (['120' => 120, '999999999' => 86_400, 'soon' => null] as $header => $expected) {
            $factory = $this->factory(['/wp-json/wc/v3/system_status' => Factory::response('', 429, ['Retry-After' => $header])]);

            try {
                $this->connector($factory)->verify($this->access());
                $this->fail('A 429 was not reported.');
            } catch (ConnectorFailure $failure) {
                $this->assertSame(ConnectorFailureReason::RateLimited, $failure->reason);
                $this->assertSame($expected, $failure->retryAfterSeconds);
            }
        }
    }

    public function test_a_transport_error_never_leaks_its_message_or_the_credentials(): void
    {
        $factory = new Factory;
        $factory->fake(static function (): never {
            throw new ConnectException('cURL error 7: Failed to connect using '.self::KEY.':'.self::SECRET, new PsrRequest('GET', 'https://shop.example.test'));
        });

        try {
            $this->connector($factory)->verify($this->access());
            $this->fail('A transport error was swallowed.');
        } catch (ConnectorFailure $failure) {
            $this->assertSame(ConnectorFailureReason::Unavailable, $failure->reason);
            $this->assertNull($failure->getPrevious());

            foreach ([$failure->getMessage(), $failure->getTraceAsString(), (string) $failure] as $form) {
                $this->assertStringNotContainsString(self::SECRET, $form);
                $this->assertStringNotContainsString(self::KEY, $form);
            }
        }
    }

    public function test_the_operations_of_later_slices_are_not_available_yet(): void
    {
        $connector = $this->connector($this->factory([]));
        $calls = [
            fn () => $connector->pushStock($this->access(), [new OutboundStock('1', '1')]),
            fn () => $connector->pushPrices($this->access(), []),
            fn () => $connector->upsertProducts($this->access(), []),
            fn () => $connector->registerWebhooks($this->access(), 'https://app.example/h', 'secret'),
            fn () => $connector->removeWebhooks($this->access(), []),
            fn () => $connector->verifyWebhook('{}', [], ['secret']),
            fn () => $connector->fetchOrder($this->access(), '1'),
            fn () => $connector->listOrdersModifiedSince($this->access(), CarbonImmutable::now(), null, 10),
        ];

        foreach ($calls as $call) {
            try {
                $call();
                $this->fail('An operation of a later slice answered.');
            } catch (InvalidChannelOperation $exception) {
                $this->assertSame('operation_not_available', $exception->reason);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $routes
     */
    private function factory(array $routes): Factory
    {
        $factory = new Factory;
        $factory->fake($routes === [] ? [] : array_combine(array_map(static fn (string $path): string => 'https://shop.example.test'.$path.'*', array_keys($routes)), array_values($routes)));

        return $factory;
    }

    private function connector(Factory $factory): WooCommerceConnector
    {
        return new WooCommerceConnector(new WooCommerceClient($factory));
    }

    private function access(): ConnectionAccess
    {
        return new ConnectionAccess(new OutboundTarget('https://shop.example.test', 'shop.example.test', '93.184.216.34'), ['consumer_key' => self::KEY, 'consumer_secret' => self::SECRET]);
    }

    private function expectFailure(ConnectorFailureReason $reason, callable $call): void
    {
        try {
            $call();
        } catch (ConnectorFailure $failure) {
            $this->assertSame($reason, $failure->reason);

            return;
        }

        $this->fail('Expected a connector failure: '.$reason->value);
    }
}
