<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsAllegro\Tests;

use Carbon\CarbonImmutable;
use Closure;
use FountainTrade\Channels\Contracts\ConnectionAccess;
use FountainTrade\Channels\Contracts\ConnectorFailure;
use FountainTrade\Channels\Contracts\ConnectorFailureReason;
use FountainTrade\Channels\Contracts\FieldGroup;
use FountainTrade\Channels\Contracts\OutboundImage;
use FountainTrade\Channels\Contracts\OutboundProduct;
use FountainTrade\Channels\Contracts\OutboundTarget;
use FountainTrade\Channels\Contracts\PushItemResult;
use FountainTrade\Channels\Contracts\PushResult;
use FountainTrade\Channels\Contracts\PushStatus;
use FountainTrade\ChannelsAllegro\AllegroConnector;
use FountainTrade\ChannelsAllegro\Http\AllegroClient;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Tests\TestCase;

final class AllegroOfferPublishTest extends TestCase
{
    private const string TOKEN = 'access-canary-123456';

    private Factory $http;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('channels-allegro', ['environment' => 'production', 'client_id' => 'client-1', 'client_secret' => 'secret-canary-999', 'user_agent' => 'Vendolum/1.0 (+https://vendolum.com)', 'offer_creation' => true]);
        $this->http = new Factory;
    }

    private function connector(Closure $responder): AllegroConnector
    {
        $this->http->fake($responder);

        return new AllegroConnector(new AllegroClient($this->http));
    }

    /**
     * @param  array<string, mixed>|null  $template
     */
    private function access(?array $template = null, bool $withTemplate = true): ConnectionAccess
    {
        $credentials = ['access_token' => self::TOKEN, 'refresh_token' => 'refresh-canary'];

        if ($withTemplate) {
            $credentials['offer_template'] = (string) json_encode($template ?? $this->template());
        }

        return new ConnectionAccess(new OutboundTarget('https://api.allegro.pl', 'api.allegro.pl', '93.184.216.34'), $credentials);
    }

    /**
     * @return array<string, mixed>
     */
    private function template(): array
    {
        return ['category_id' => '4713', 'shipping_rates_id' => 'a1b2-c3', 'location' => ['country_code' => 'HU', 'city' => 'Budapest', 'post_code' => '1011', 'province' => 'budapest'], 'return_policy_id' => 'rp-1'];
    }

    private function product(bool $draft = true, ?int $price = 12900, string $name = 'Oak chair', ?OutboundImage $image = null): OutboundProduct
    {
        return new OutboundProduct('key-1', null, 'SKU-1', $name, 'Solid <b>oak</b>', $price, 'PLN', '4', $draft, $image);
    }

    private function item(PushResult $result): PushItemResult
    {
        return $result->resultFor('key-1') ?? $this->fail('No result');
    }

    /**
     * @return list<Request>
     */
    private function sent(string $method): array
    {
        return array_values(array_filter(
            array_map(static fn (array $pair): Request => $pair[0], $this->http->recorded()->all()),
            static fn (Request $request): bool => $request->method() === $method,
        ));
    }

    /**
     * @param  list<array<string, mixed>>  $offers
     */
    private function market(array $offers = []): Closure
    {
        return fn (Request $request) => match ($request->method()) {
            'GET' => $this->http->response(['offers' => $offers, 'totalCount' => count($offers)]),
            'POST' => $this->http->response(['id' => '777000111'], 201),
            default => $this->http->response([], 200),
        };
    }

    public function test_the_publishing_capability_is_off_unless_the_platform_enables_it(): void
    {
        config()->set('channels-allegro.offer_creation', false);
        $connector = $this->connector($this->market());

        $this->assertFalse($connector->capabilities()->supports(FieldGroup::Product));
        $this->assertFalse($connector->capabilities()->storesMetadata);
        $this->assertSame('product_publish_unsupported', $this->item($connector->upsertProducts($this->access(), [$this->product()]))->errorCode);
        $this->assertSame([], $this->http->recorded()->all());
    }

    public function test_the_enabled_connector_advertises_product_publishing(): void
    {
        $capabilities = $this->connector($this->market())->capabilities();

        $this->assertTrue($capabilities->supports(FieldGroup::Product));
        $this->assertTrue($capabilities->storesMetadata);
        $this->assertSame(['access_token', 'refresh_token', 'access_expires_at'], $capabilities->credentialFields);
    }

    public function test_a_new_product_becomes_an_inactive_draft_offer_keyed_by_its_sku(): void
    {
        $image = new OutboundImage('https://cdn.example.com/i/1.webp', CarbonImmutable::now()->addHour(), 'v1');
        $connector = $this->connector($this->market());

        $result = $this->item($connector->upsertProducts($this->access(), [$this->product(image: $image)]));

        $this->assertSame(PushStatus::Ok, $result->status);
        $this->assertSame('777000111', $result->externalId);
        $lookup = $this->sent('GET')[0];
        $this->assertStringContainsString('external.id=SKU-1', $lookup->url());
        $post = $this->sent('POST')[0];
        $this->assertSame('https://api.allegro.pl/sale/product-offers', $post->url());
        $this->assertSame('Vendolum/1.0 (+https://vendolum.com)', $post->header('User-Agent')[0]);
        $body = $post->data();
        $this->assertSame('INACTIVE', $body['publication']['status']);
        $this->assertSame('SKU-1', $body['external']['id']);
        $this->assertSame('Oak chair', $body['name']);
        $this->assertSame(['id' => '4713'], $body['category']);
        $this->assertSame(['format' => 'BUY_NOW', 'price' => ['amount' => '129.00', 'currency' => 'PLN']], $body['sellingMode']);
        $this->assertSame(['available' => 4, 'unit' => 'UNIT'], $body['stock']);
        $this->assertSame(['shippingRates' => ['id' => 'a1b2-c3']], $body['delivery']);
        $this->assertSame(['countryCode' => 'HU', 'city' => 'Budapest', 'postCode' => '1011', 'province' => 'BUDAPEST'], $body['location']);
        $this->assertSame(['returnPolicy' => ['id' => 'rp-1']], $body['afterSalesServices']);
        $this->assertSame(['https://cdn.example.com/i/1.webp'], $body['images']);
        $this->assertSame('<p>Solid oak</p>', $body['description']['sections'][0]['items'][0]['content']);
    }

    public function test_a_live_publish_request_is_refused_without_any_call(): void
    {
        $connector = $this->connector($this->market());

        $result = $this->item($connector->upsertProducts($this->access(), [$this->product(draft: false)]));

        $this->assertSame(PushStatus::Rejected, $result->status);
        $this->assertSame('live_publish_not_allowed', $result->errorCode);
        $this->assertSame([], $this->http->recorded()->all());
    }

    public function test_a_missing_or_broken_offer_template_is_reported_without_a_call(): void
    {
        $connector = $this->connector($this->market());
        $broken = [...$this->template(), 'category_id' => 'abc'];
        $noLocation = $this->template();
        unset($noLocation['location']);

        foreach ([$this->access(withTemplate: false), $this->access($broken), $this->access($noLocation)] as $access) {
            $this->assertSame('offer_template_missing', $this->item($connector->upsertProducts($access, [$this->product()]))->errorCode);
        }

        $this->assertSame([], $this->http->recorded()->all());
    }

    public function test_an_invalid_product_is_rejected_without_a_call(): void
    {
        $connector = $this->connector($this->market());

        foreach ([$this->product(price: null), $this->product(price: 0), $this->product(name: '   ')] as $product) {
            $this->assertSame('invalid_product', $this->item($connector->upsertProducts($this->access(), [$product]))->errorCode);
        }

        $this->assertSame([], $this->http->recorded()->all());
    }

    public function test_an_existing_draft_with_the_same_sku_is_updated_in_place_and_not_duplicated(): void
    {
        $connector = $this->connector($this->market([['id' => '555', 'publication' => ['status' => 'INACTIVE']]]));

        $result = $this->item($connector->upsertProducts($this->access(), [$this->product()]));

        $this->assertSame(PushStatus::Ok, $result->status);
        $this->assertSame('555', $result->externalId);
        $this->assertSame([], $this->sent('POST'));
        $patch = $this->sent('PATCH')[0];
        $this->assertSame('https://api.allegro.pl/sale/product-offers/555', $patch->url());
        $this->assertArrayNotHasKey('publication', $patch->data());
        $this->assertSame('129.00', $patch->data()['sellingMode']['price']['amount']);
    }

    public function test_an_offer_that_is_not_our_draft_is_never_touched(): void
    {
        $connector = $this->connector($this->market([['id' => '555', 'publication' => ['status' => 'ACTIVE']]]));

        $result = $this->item($connector->upsertProducts($this->access(), [$this->product()]));

        $this->assertSame('sku_taken', $result->errorCode);
        $this->assertSame([], $this->sent('POST'));
        $this->assertSame([], $this->sent('PATCH'));
    }

    public function test_two_offers_with_the_same_sku_are_ambiguous(): void
    {
        $connector = $this->connector($this->market([['id' => '1', 'publication' => ['status' => 'INACTIVE']], ['id' => '2', 'publication' => ['status' => 'INACTIVE']]]));

        $this->assertSame('sku_ambiguous', $this->item($connector->upsertProducts($this->access(), [$this->product()]))->errorCode);
        $this->assertSame([], $this->sent('POST'));
    }

    public function test_a_rate_limited_create_is_a_connector_failure_without_secrets(): void
    {
        $connector = $this->connector(fn (Request $request) => $request->method() === 'GET'
            ? $this->http->response(['offers' => [], 'totalCount' => 0])
            : $this->http->response('slow down', 429, ['Retry-After' => '30']));

        try {
            $connector->upsertProducts($this->access(), [$this->product()]);
            $this->fail('The call did not fail.');
        } catch (ConnectorFailure $failure) {
            $this->assertSame(ConnectorFailureReason::RateLimited, $failure->reason);
            $this->assertStringNotContainsString(self::TOKEN, (string) json_encode($failure->getMessage()));
        }
    }

    public function test_a_create_response_without_an_id_is_an_invalid_response(): void
    {
        $connector = $this->connector(fn (Request $request) => $request->method() === 'GET'
            ? $this->http->response(['offers' => [], 'totalCount' => 0])
            : $this->http->response(['unexpected' => true], 201));

        $this->expectException(ConnectorFailure::class);

        $connector->upsertProducts($this->access(), [$this->product()]);
    }
}
