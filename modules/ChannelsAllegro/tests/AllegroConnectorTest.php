<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsAllegro\Tests;

use Carbon\CarbonImmutable;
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
use FountainTrade\ChannelsAllegro\AllegroConnector;
use FountainTrade\ChannelsAllegro\Http\AllegroClient;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Tests\TestCase;

final class AllegroConnectorTest extends TestCase
{
    private const string TOKEN = 'access-canary-123456';

    private const string REFRESH = 'refresh-canary-654321';

    private Factory $http;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('channels-allegro', ['environment' => 'production', 'client_id' => 'client-1', 'client_secret' => 'secret-canary-999', 'user_agent' => 'Vendolum/1.0 (+https://vendolum.com)']);
        $this->http = new Factory;
    }

    /**
     * @param  array<string, mixed>  $fakes
     */
    private function connector(array $fakes): AllegroConnector
    {
        $this->http->fake($fakes);

        return new AllegroConnector(new AllegroClient($this->http));
    }

    private function access(string $host = 'api.allegro.pl', ?string $expiresAt = null): ConnectionAccess
    {
        $credentials = ['access_token' => self::TOKEN, 'refresh_token' => self::REFRESH];

        if ($expiresAt !== null) {
            $credentials['access_expires_at'] = $expiresAt;
        }

        return new ConnectionAccess(new OutboundTarget('https://'.$host, $host, '93.184.216.34'), $credentials);
    }

    /**
     * @return list<Request>
     */
    private function sent(string $needle): array
    {
        return array_values(array_filter(
            array_map(static fn (array $pair): Request => $pair[0], $this->http->recorded()->all()),
            static fn (Request $request): bool => str_contains($request->url(), $needle),
        ));
    }

    private function item(PushResult $result, string $key): PushItemResult
    {
        return $result->resultFor($key) ?? $this->fail('No result for '.$key);
    }

    private function failureOf(callable $call): ConnectorFailure
    {
        try {
            $call();
        } catch (ConnectorFailure $failure) {
            return $failure;
        }

        $this->fail('The call did not fail.');
    }

    public function test_the_capabilities_describe_a_polling_gross_priced_stock_and_price_channel(): void
    {
        $capabilities = $this->connector([])->capabilities();

        $this->assertSame('channels.allegro', $this->connector([])->featureFlag());
        $this->assertFalse($capabilities->supportsWebhooks);
        $this->assertSame(PriceBasis::Gross, $capabilities->priceBasis);
        $this->assertTrue($capabilities->integerStock);
        $this->assertTrue($capabilities->providesRevision);
        $this->assertTrue($capabilities->supports(FieldGroup::Stock));
        $this->assertTrue($capabilities->supports(FieldGroup::Price));
        $this->assertFalse($capabilities->supports(FieldGroup::Product));
        $this->assertSame(['access_token', 'refresh_token', 'access_expires_at'], $capabilities->credentialFields);
    }

    public function test_the_connector_is_registered_under_its_key(): void
    {
        $this->assertInstanceOf(AllegroConnector::class, $this->app->make(ConnectorRegistry::class)->get('allegro'));
    }

    public function test_verify_reads_the_account_and_sends_the_documented_headers(): void
    {
        $connector = $this->connector(['api.allegro.pl/me' => $this->http->response(['id' => '1', 'login' => 'shop-login', 'baseMarketplace' => ['id' => 'allegro-hu']])]);

        $profile = $connector->verify($this->access());

        $this->assertSame('shop-login', $profile->name);
        $this->assertSame('HUF', $profile->currencyCode);
        $this->assertTrue($profile->pricesIncludeTax);
        $request = $this->sent('/me')[0];
        $this->assertSame('Bearer '.self::TOKEN, $request->header('Authorization')[0]);
        $this->assertSame('application/vnd.allegro.public.v1+json', $request->header('Accept')[0]);
        $this->assertSame('Vendolum/1.0 (+https://vendolum.com)', $request->header('User-Agent')[0]);
    }

    public function test_verify_refuses_an_unknown_marketplace(): void
    {
        $connector = $this->connector(['api.allegro.pl/me' => $this->http->response(['login' => 'x', 'baseMarketplace' => ['id' => 'allegro-xx']])]);

        $this->assertSame(ConnectorFailureReason::InvalidResponse, $this->failureOf(fn () => $connector->verify($this->access()))->reason);
    }

    public function test_the_token_never_leaves_for_a_host_that_is_not_allegro(): void
    {
        $connector = $this->connector(['*' => $this->http->response([])]);

        $failure = $this->failureOf(fn () => $connector->verify($this->access('evil.example.com')));

        $this->assertSame(ConnectorFailureReason::BlockedAddress, $failure->reason);
        $this->http->assertNothingSent();
    }

    public function test_the_sandbox_environment_accepts_only_the_sandbox_host(): void
    {
        config()->set('channels-allegro.environment', 'sandbox');
        $connector = $this->connector(['*' => $this->http->response(['login' => 'x', 'baseMarketplace' => ['id' => 'allegro-pl']])]);

        $this->assertSame(ConnectorFailureReason::BlockedAddress, $this->failureOf(fn () => $connector->verify($this->access('api.allegro.pl')))->reason);
        $this->assertSame('x', $connector->verify($this->access('api.allegro.pl.allegrosandbox.pl'))->name);
    }

    public function test_a_missing_user_agent_stops_the_call_before_any_request(): void
    {
        config()->set('channels-allegro.user_agent', null);
        $connector = $this->connector(['*' => $this->http->response([])]);

        $this->assertSame(ConnectorFailureReason::Unavailable, $this->failureOf(fn () => $connector->verify($this->access()))->reason);
        $this->http->assertNothingSent();
    }

    public function test_http_errors_map_to_failure_reasons_without_leaking_the_token(): void
    {
        foreach ([401 => ConnectorFailureReason::Unauthorized, 403 => ConnectorFailureReason::Forbidden, 404 => ConnectorFailureReason::NotFound, 500 => ConnectorFailureReason::Unavailable, 418 => ConnectorFailureReason::InvalidResponse] as $status => $reason) {
            $this->http = new Factory;
            $connector = $this->connector(['api.allegro.pl/*' => $this->http->response(['error' => self::TOKEN], $status)]);

            $failure = $this->failureOf(fn () => $connector->verify($this->access()));

            $this->assertSame($reason, $failure->reason);
            $this->assertStringNotContainsString(self::TOKEN, $failure->getMessage());
        }

        $this->http = new Factory;
        $limited = $this->connector(['api.allegro.pl/*' => $this->http->response([], 429, ['Retry-After' => '45'])]);
        $failure = $this->failureOf(fn () => $limited->verify($this->access()));

        $this->assertSame(ConnectorFailureReason::RateLimited, $failure->reason);
        $this->assertSame(45, $failure->retryAfterSeconds);
    }

    public function test_listing_maps_active_offers_and_pages_by_offset(): void
    {
        $offers = [
            ['id' => '111', 'name' => 'Mug', 'external' => ['id' => 'SKU-1'], 'stock' => ['available' => 7], 'sellingMode' => ['price' => ['amount' => '12.34', 'currency' => 'PLN']]],
            ['id' => '222', 'name' => 'Cup', 'stock' => ['available' => 0], 'sellingMode' => ['price' => ['amount' => '5.00', 'currency' => 'PLN']]],
        ];
        $connector = $this->connector(['api.allegro.pl/sale/offers*' => $this->http->response(['offers' => $offers, 'count' => 2, 'totalCount' => 5])]);

        $page = $connector->listProducts($this->access(), '10', 2);

        $this->assertCount(2, $page->items);
        $this->assertSame('111', $page->items[0]->externalId);
        $this->assertSame('SKU-1', $page->items[0]->sku);
        $this->assertSame('7', $page->items[0]->stockQuantity);
        $this->assertSame(1234, $page->items[0]->priceMinor);
        $this->assertNull($page->items[1]->sku);
        $this->assertSame('12', $page->nextCursor);
        $query = $this->sent('/sale/offers')[0]->url();
        $this->assertStringContainsString('offset=10', $query);
        $this->assertStringContainsString('publication.status=ACTIVE', $query);
    }

    public function test_the_last_page_has_no_cursor(): void
    {
        $connector = $this->connector(['api.allegro.pl/sale/offers*' => $this->http->response(['offers' => [['id' => '1', 'name' => 'A']], 'count' => 1, 'totalCount' => 1])]);

        $this->assertNull($connector->listProducts($this->access(), null, 10)->nextCursor);
    }

    public function test_stock_is_sent_as_one_fixed_quantity_command_per_value_and_reports_each_offer(): void
    {
        $connector = $this->connector([
            'api.allegro.pl/sale/offer-quantity-change-commands/*/tasks*' => $this->http->response(['tasks' => [
                ['offer' => ['id' => '1'], 'status' => 'SUCCESS'],
                ['offer' => ['id' => '2'], 'status' => 'FAIL', 'errors' => [['code' => 'OFFER_ENDED', 'message' => 'free text']]],
                ['offer' => ['id' => '3'], 'status' => 'NEW'],
            ]]),
            'api.allegro.pl/sale/offer-quantity-change-commands/*' => $this->http->response(['id' => 'x', 'taskCount' => ['total' => 3]], 201),
        ]);

        $result = $connector->pushStock($this->access(), [new OutboundStock('1', '7'), new OutboundStock('2', '7'), new OutboundStock('3', '7'), new OutboundStock('4', '0'), new OutboundStock('5', 'x')]);

        $this->assertSame(PushStatus::Ok, $this->item($result, '1')->status);
        $this->assertSame('OFFER_ENDED', $this->item($result, '2')->errorCode);
        $this->assertSame(PushStatus::Rejected, $this->item($result, '2')->status);
        $this->assertSame('command_pending', $this->item($result, '3')->errorCode);
        $this->assertSame(PushStatus::Retryable, $this->item($result, '3')->status);
        $this->assertSame('zero_stock_unsupported', $this->item($result, '4')->errorCode);
        $this->assertSame('invalid_quantity', $this->item($result, '5')->errorCode);

        $puts = array_values(array_filter($this->sent('offer-quantity-change-commands'), static fn (Request $request): bool => $request->method() === 'PUT'));
        $this->assertCount(1, $puts);
        $this->assertSame(['modification' => ['changeType' => 'FIXED', 'value' => 7], 'offerCriteria' => [['type' => 'CONTAINS_OFFERS', 'offers' => [['id' => '1'], ['id' => '2'], ['id' => '3']]]]], $puts[0]->data());
        $this->assertMatchesRegularExpression('#/sale/offer-quantity-change-commands/[0-9a-f-]{36}$#', $puts[0]->url());
    }

    public function test_different_quantities_go_into_separate_commands(): void
    {
        $connector = $this->connector([
            'api.allegro.pl/sale/offer-quantity-change-commands/*/tasks*' => $this->http->response(['tasks' => []]),
            'api.allegro.pl/sale/offer-quantity-change-commands/*' => $this->http->response([], 201),
        ]);

        $result = $connector->pushStock($this->access(), [new OutboundStock('1', '3'), new OutboundStock('2', '4')]);

        $puts = array_filter($this->sent('offer-quantity-change-commands'), static fn (Request $request): bool => $request->method() === 'PUT');
        $this->assertCount(2, $puts);
        $this->assertSame('task_missing', $this->item($result, '1')->errorCode);
    }

    public function test_a_rejected_or_conflicting_command_is_reported_per_offer(): void
    {
        $rejected = $this->connector(['api.allegro.pl/sale/*' => $this->http->response(['errors' => []], 422)]);
        $result = $rejected->pushStock($this->access(), [new OutboundStock('1', '3')]);
        $this->assertSame(PushStatus::Rejected, $this->item($result, '1')->status);
        $this->assertSame('command_rejected', $this->item($result, '1')->errorCode);

        $this->http = new Factory;
        $conflict = $this->connector(['api.allegro.pl/sale/*' => $this->http->response([], 409)]);
        $this->assertSame(PushStatus::Retryable, $this->item($conflict->pushStock($this->access(), [new OutboundStock('1', '3')]), '1')->status);
    }

    public function test_a_throttled_command_surfaces_the_failure_for_the_engine_to_back_off(): void
    {
        $connector = $this->connector(['api.allegro.pl/sale/*' => $this->http->response([], 429, ['Retry-After' => '30'])]);

        $failure = $this->failureOf(fn () => $connector->pushStock($this->access(), [new OutboundStock('1', '3')]));

        $this->assertSame(ConnectorFailureReason::RateLimited, $failure->reason);
        $this->assertSame(30, $failure->retryAfterSeconds);
    }

    public function test_prices_are_sent_as_fixed_gross_prices_grouped_by_value(): void
    {
        $connector = $this->connector([
            'api.allegro.pl/sale/offer-price-change-commands/*/tasks*' => $this->http->response(['tasks' => [['offer' => ['id' => '1'], 'status' => 'SUCCESS'], ['offer' => ['id' => '2'], 'status' => 'SUCCESS']]]),
            'api.allegro.pl/sale/offer-price-change-commands/*' => $this->http->response([], 201),
        ]);

        $result = $connector->pushPrices($this->access(), [
            new OutboundPrice('1', 1234, 'PLN', PriceBasis::Gross),
            new OutboundPrice('2', 1234, 'PLN', PriceBasis::StoreDeclared),
            new OutboundPrice('3', 1234, 'PLN', PriceBasis::Net),
            new OutboundPrice('4', 0, 'PLN', PriceBasis::Gross),
        ]);

        $this->assertSame(PushStatus::Ok, $this->item($result, '1')->status);
        $this->assertSame(PushStatus::Ok, $this->item($result, '2')->status);
        $this->assertSame('invalid_price', $this->item($result, '3')->errorCode);
        $this->assertSame('invalid_price', $this->item($result, '4')->errorCode);
        $puts = array_values(array_filter($this->sent('offer-price-change-commands'), static fn (Request $request): bool => $request->method() === 'PUT'));
        $this->assertCount(1, $puts);
        $this->assertSame(['type' => 'FIXED_PRICE', 'price' => ['amount' => '12.34', 'currency' => 'PLN']], $puts[0]->data()['modification']);
    }

    public function test_publishing_and_webhooks_are_not_offered(): void
    {
        $connector = $this->connector([]);
        $product = new OutboundProduct('key-1', null, 'SKU', 'Name', null, 100, 'PLN', null);

        $this->assertSame(PushStatus::Rejected, $this->item($connector->upsertProducts($this->access(), [$product]), 'key-1')->status);
        $this->assertSame([], $connector->registerWebhooks($this->access(), 'https://app.example.com/hook', 'secret'));
        $this->assertSame([], $connector->listWebhooks($this->access()));
        $this->assertNull($connector->verifyWebhook('{}', [], ['secret']));
    }

    public function test_the_expiry_is_read_from_the_credentials_and_a_missing_one_counts_as_expired(): void
    {
        $connector = $this->connector([]);
        $future = CarbonImmutable::now()->addHours(3);

        $this->assertSame($future->getTimestamp(), $connector->credentialsExpireAt($this->access(expiresAt: (string) $future->getTimestamp()))?->getTimestamp());
        $this->assertSame(0, $connector->credentialsExpireAt($this->access())?->getTimestamp());
    }

    public function test_the_refresh_posts_the_refresh_token_with_client_authentication_and_returns_the_new_set(): void
    {
        $connector = $this->connector(['allegro.pl/auth/oauth/token' => $this->http->response(['access_token' => 'new-access', 'refresh_token' => 'new-refresh', 'expires_in' => 43199, 'token_type' => 'bearer'])]);

        $fresh = $connector->refreshCredentials($this->access());

        $this->assertSame('new-access', $fresh['access_token']);
        $this->assertSame('new-refresh', $fresh['refresh_token']);
        $this->assertEqualsWithDelta(CarbonImmutable::now()->addSeconds(43199)->getTimestamp(), (int) $fresh['access_expires_at'], 5);
        $request = $this->sent('/auth/oauth/token')[0];
        $this->assertSame('https://allegro.pl/auth/oauth/token', $request->url());
        $this->assertSame('Basic '.base64_encode('client-1:secret-canary-999'), $request->header('Authorization')[0]);
        $this->assertSame(['grant_type' => 'refresh_token', 'refresh_token' => self::REFRESH], $request->data());
    }

    public function test_the_sandbox_refresh_uses_the_sandbox_auth_host(): void
    {
        config()->set('channels-allegro.environment', 'sandbox');
        $connector = $this->connector(['*' => $this->http->response(['access_token' => 'a', 'refresh_token' => 'b', 'expires_in' => 100])]);

        $connector->refreshCredentials($this->access('api.allegro.pl.allegrosandbox.pl'));

        $this->assertSame('https://allegro.pl.allegrosandbox.pl/auth/oauth/token', $this->sent('/auth/oauth/token')[0]->url());
    }

    public function test_a_rejected_refresh_token_is_unauthorized_and_a_malformed_answer_is_invalid(): void
    {
        $rejected = $this->connector(['allegro.pl/auth/oauth/token' => $this->http->response(['error' => 'invalid_grant'], 400)]);
        $this->assertSame(ConnectorFailureReason::Unauthorized, $this->failureOf(fn () => $rejected->refreshCredentials($this->access()))->reason);

        $this->http = new Factory;
        $malformed = $this->connector(['allegro.pl/auth/oauth/token' => $this->http->response(['access_token' => 'a'])]);
        $this->assertSame(ConnectorFailureReason::InvalidResponse, $this->failureOf(fn () => $malformed->refreshCredentials($this->access()))->reason);
    }

    public function test_a_missing_client_configuration_stops_the_refresh_without_a_request(): void
    {
        config()->set('channels-allegro.client_secret', null);
        $connector = $this->connector(['*' => $this->http->response([])]);

        $this->assertSame(ConnectorFailureReason::Unavailable, $this->failureOf(fn () => $connector->refreshCredentials($this->access()))->reason);
        $this->http->assertNothingSent();
    }

    public function test_an_order_is_mapped_with_gross_amounts_and_an_unknown_vat_rate(): void
    {
        $id = '11111111-2222-3333-4444-555555555555';
        $connector = $this->connector(['api.allegro.pl/order/checkout-forms/'.$id => $this->http->response($this->checkoutForm($id))]);

        $order = $connector->fetchOrder($this->access(), $id);

        $this->assertNotNull($order);
        $this->assertSame($id, $order->externalId);
        $this->assertSame('READY_FOR_PROCESSING', $order->externalStatus);
        $this->assertSame('PLN', $order->currencyCode);
        $this->assertSame(3468, $order->grossTotalMinor);
        $this->assertSame(3468, $order->netTotalMinor);
        $this->assertSame(0, $order->taxTotalMinor);
        $this->assertSame(1000, $order->shippingGrossMinor);
        $this->assertTrue($order->pricesIncludeTax);
        $this->assertSame('rev-1', $order->revision);
        $this->assertSame('Please hurry', $order->buyerNote);
        $this->assertSame('ONLINE', $order->paymentMethodTitle);
        $this->assertNotNull($order->paidAt);
        $this->assertCount(1, $order->lines);
        $this->assertSame('111', $order->lines[0]->externalProductId);
        $this->assertSame('SKU-1', $order->lines[0]->sku);
        $this->assertSame('2', $order->lines[0]->quantity);
        $this->assertSame(1234, $order->lines[0]->unitPriceGrossMinor);
        $this->assertSame(2468, $order->lines[0]->lineGrossMinor);
        $this->assertNull($order->lines[0]->vatRateBasisPoints);
        $this->assertSame('Anna', $order->buyer['billing_first_name']);
        $this->assertSame('Budapest', $order->buyer['shipping_city']);
        $this->assertSame(0, $order->discountGrossMinor);
    }

    public function test_an_unknown_or_malformed_order_id_is_a_miss_and_a_broken_form_is_invalid(): void
    {
        $connector = $this->connector(['api.allegro.pl/order/checkout-forms/*' => $this->http->response([], 404)]);

        $this->assertNull($connector->fetchOrder($this->access(), '11111111-2222-3333-4444-555555555555'));
        $this->assertNull($connector->fetchOrder($this->access(), '../../me'));
        $this->assertCount(1, $this->sent('/order/checkout-forms'));

        $this->http = new Factory;
        $broken = $this->connector(['api.allegro.pl/order/checkout-forms/*' => $this->http->response(['id' => 'x'])]);
        $this->assertSame(ConnectorFailureReason::InvalidResponse, $this->failureOf(fn () => $broken->fetchOrder($this->access(), '11111111-2222-3333-4444-555555555555'))->reason);
    }

    public function test_the_order_list_filters_by_update_time_and_pages_by_offset(): void
    {
        $id = '11111111-2222-3333-4444-555555555555';
        $connector = $this->connector(['api.allegro.pl/order/checkout-forms*' => $this->http->response(['checkoutForms' => [$this->checkoutForm($id)], 'count' => 1, 'totalCount' => 3])]);

        $page = $connector->listOrdersModifiedSince($this->access(), CarbonImmutable::parse('2026-12-01 10:00:00', 'UTC'), null, 1);

        $this->assertCount(1, $page->items);
        $this->assertSame('1', $page->nextCursor);
        $url = urldecode($this->sent('/order/checkout-forms')[0]->url());
        $this->assertStringContainsString('updatedAt.gte=2026-12-01T10:00:00.000Z', $url);
        $this->assertStringContainsString('limit=1', $url);
    }

    /**
     * @return array<string, mixed>
     */
    private function checkoutForm(string $id): array
    {
        return [
            'id' => $id,
            'revision' => 'rev-1',
            'status' => 'READY_FOR_PROCESSING',
            'updatedAt' => '2026-12-10T09:30:00.000Z',
            'messageToSeller' => 'ignored',
            'note' => ['text' => 'Please hurry'],
            'buyer' => ['id' => 'b1', 'email' => 'relay@example.com', 'login' => 'buyer1', 'firstName' => 'Anna', 'lastName' => 'Kovacs', 'guest' => false, 'phoneNumber' => '+36123', 'address' => ['street' => 'Fo utca 1', 'city' => 'Budapest', 'postCode' => '1011', 'countryCode' => 'HU']],
            'payment' => ['id' => 'p1', 'type' => 'ONLINE', 'finishedAt' => '2026-12-10T09:29:00.000Z', 'paidAmount' => ['amount' => '34.68', 'currency' => 'PLN']],
            'delivery' => ['cost' => ['amount' => '10.00', 'currency' => 'PLN'], 'address' => ['firstName' => 'Anna', 'lastName' => 'Kovacs', 'street' => 'Fo utca 1', 'city' => 'Budapest', 'zipCode' => '1011', 'countryCode' => 'HU']],
            'lineItems' => [['id' => 'l1', 'quantity' => 2, 'boughtAt' => '2026-12-10T09:20:00.000Z', 'originalPrice' => ['amount' => '12.34', 'currency' => 'PLN'], 'price' => ['amount' => '12.34', 'currency' => 'PLN'], 'offer' => ['id' => '111', 'name' => 'Mug', 'external' => ['id' => 'SKU-1']]]],
            'surcharges' => [],
            'summary' => ['totalToPay' => ['amount' => '34.68', 'currency' => 'PLN']],
        ];
    }
}
