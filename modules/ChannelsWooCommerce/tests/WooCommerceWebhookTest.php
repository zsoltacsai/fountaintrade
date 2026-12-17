<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsWooCommerce\Tests;

use FountainTrade\Channels\Contracts\ConnectionAccess;
use FountainTrade\Channels\Contracts\ConnectorFailure;
use FountainTrade\Channels\Contracts\ConnectorFailureReason;
use FountainTrade\Channels\Contracts\OutboundTarget;
use FountainTrade\ChannelsWooCommerce\Http\WooCommerceClient;
use FountainTrade\ChannelsWooCommerce\Tests\Support\Fixtures;
use FountainTrade\ChannelsWooCommerce\WooCommerceConnector;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Tests\TestCase;

final class WooCommerceWebhookTest extends TestCase
{
    /**
     * @var list<Request>
     */
    private array $sent = [];

    public function test_it_registers_one_webhook_per_order_topic_with_the_url_and_the_secret(): void
    {
        $connector = $this->connector(fn () => Fixtures::response('webhook_created'));

        $hooks = $connector->registerWebhooks($this->access(), 'https://app.example/api/channels/v1/hooks/abc', 'the-secret');

        $this->assertCount(3, $hooks);
        $this->assertSame(['order.created', 'order.updated', 'order.deleted'], array_map(static fn ($hook): string => $hook->topic, $hooks));
        $this->assertTrue($hooks[0]->active);
        $this->assertCount(3, $this->sent);

        foreach ($this->sent as $index => $request) {
            $this->assertSame('POST', $request->method());
            $this->assertStringEndsWith('/wp-json/wc/v3/webhooks', $request->url());
            $this->assertSame($hooks[$index]->topic, $request->data()['topic']);
            $this->assertSame('https://app.example/api/channels/v1/hooks/abc', $request->data()['delivery_url']);
            $this->assertSame('the-secret', $request->data()['secret']);
        }
    }

    public function test_a_failed_registration_removes_the_webhooks_it_already_created(): void
    {
        $calls = 0;
        $connector = $this->connector(function () use (&$calls) {
            $calls++;

            return $calls === 1 ? Fixtures::response('webhook_created') : Fixtures::response('error_write_permission');
        });

        try {
            $connector->registerWebhooks($this->access(), 'https://app.example/hooks/x', 'the-secret');
            $this->fail('The registration should have failed.');
        } catch (ConnectorFailure $failure) {
            $this->assertSame(ConnectorFailureReason::Unauthorized, $failure->reason);
        }

        $deletes = array_values(array_filter($this->sent, static fn (Request $request): bool => $request->method() === 'DELETE'));
        $this->assertCount(1, $deletes);
        $this->assertStringContainsString('/wp-json/wc/v3/webhooks/1', $deletes[0]->url());
    }

    public function test_it_deletes_the_given_webhooks_for_good_and_skips_foreign_ids(): void
    {
        $connector = $this->connector(fn () => Fixtures::response('webhook_created'));

        $connector->removeWebhooks($this->access(), ['1', '2', 'not-a-number', '../etc']);

        $this->assertCount(2, $this->sent);

        foreach ($this->sent as $request) {
            $this->assertSame('DELETE', $request->method());
            $this->assertStringContainsString('force=true', $request->url());
        }
    }

    public function test_it_lists_the_webhooks_with_their_state_and_delivery_url(): void
    {
        $connector = $this->connector(fn () => Factory::response([
            ['id' => 12, 'topic' => 'order.created', 'status' => 'active', 'delivery_url' => 'https://app.example/api/channels/v1/hooks/abc'],
            ['id' => 13, 'topic' => 'order.updated', 'status' => 'disabled', 'delivery_url' => 'https://app.example/api/channels/v1/hooks/abc'],
            ['id' => '../x', 'topic' => 'order.deleted', 'status' => 'active'],
            'garbage',
        ]));

        $hooks = $connector->listWebhooks($this->access());

        $this->assertCount(2, $hooks);
        $this->assertSame(['12', 'order.created', true], [$hooks[0]->externalId, $hooks[0]->topic, $hooks[0]->active]);
        $this->assertSame(['13', false, 'https://app.example/api/channels/v1/hooks/abc'], [$hooks[1]->externalId, $hooks[1]->active, $hooks[1]->deliveryUrl]);
        $this->assertSame('GET', $this->sent[0]->method());
        $this->assertStringContainsString('/wp-json/wc/v3/webhooks', $this->sent[0]->url());
    }

    public function test_a_webhook_that_is_already_gone_is_not_an_error(): void
    {
        $connector = $this->connector(fn () => Factory::response(['code' => 'woocommerce_rest_webhook_invalid_id'], 404));

        $connector->removeWebhooks($this->access(), ['7']);

        $this->assertCount(1, $this->sent);
    }

    public function test_other_removal_failures_are_reported_after_the_remaining_ids_were_tried(): void
    {
        $connector = $this->connector(fn () => Factory::response([], 500));

        try {
            $connector->removeWebhooks($this->access(), ['7', '8']);
            $this->fail('The removal should have failed.');
        } catch (ConnectorFailure $failure) {
            $this->assertSame(ConnectorFailureReason::Unavailable, $failure->reason);
        }

        $this->assertCount(2, $this->sent);
    }

    public function test_the_measured_delivery_becomes_a_notice(): void
    {
        $delivery = $this->delivery();

        $notice = $this->connector(fn () => Factory::response([]))->verifyWebhook($delivery['raw_body'], $delivery['headers'], [$delivery['secret']]);

        $this->assertNotNull($notice);
        $this->assertSame('fixturedeliveryid000000000000000001', $notice->deliveryId);
        $this->assertSame('order.updated', $notice->topic);
        $this->assertSame('order', $notice->resourceType);
        $this->assertSame('21', $notice->externalId);
        $this->assertSame(hash('sha256', $delivery['raw_body']), $notice->payloadHash);
    }

    public function test_the_signature_is_checked_on_the_raw_body_with_any_of_the_secrets(): void
    {
        $delivery = $this->delivery();
        $connector = $this->connector(fn () => Factory::response([]));

        $this->assertNotNull($connector->verifyWebhook($delivery['raw_body'], $delivery['headers'], ['an-old-secret', $delivery['secret']]));
        $this->assertNull($connector->verifyWebhook($delivery['raw_body'], $delivery['headers'], ['a-wrong-secret']));
        $this->assertNull($connector->verifyWebhook($delivery['raw_body'], $delivery['headers'], []));
        $this->assertNull($connector->verifyWebhook($delivery['raw_body'].' ', $delivery['headers'], [$delivery['secret']]));

        $unsigned = $delivery['headers'];
        unset($unsigned['x-wc-webhook-signature']);
        $this->assertNull($connector->verifyWebhook($delivery['raw_body'], $unsigned, [$delivery['secret']]));
    }

    public function test_header_names_are_matched_case_insensitively(): void
    {
        $delivery = $this->delivery();
        $headers = array_combine(array_map('strtoupper', array_keys($delivery['headers'])), array_values($delivery['headers']));

        $this->assertNotNull($this->connector(fn () => Factory::response([]))->verifyWebhook($delivery['raw_body'], $headers, [$delivery['secret']]));
    }

    public function test_a_correctly_signed_body_that_is_not_an_order_payload_is_an_invalid_response(): void
    {
        $body = '{"unexpected":true}';
        $headers = ['x-wc-webhook-signature' => base64_encode(hash_hmac('sha256', $body, 'k', true))];

        try {
            $this->connector(fn () => Factory::response([]))->verifyWebhook($body, $headers, ['k']);
            $this->fail('The body should have been refused.');
        } catch (ConnectorFailure $failure) {
            $this->assertSame(ConnectorFailureReason::InvalidResponse, $failure->reason);
        }
    }

    /**
     * @return array{secret: string, headers: array<string, string>, raw_body: string}
     */
    private function delivery(): array
    {
        $decoded = json_decode((string) file_get_contents(__DIR__.'/Fixtures/WooCommerceResponses/webhook_delivery_order_updated.json'), true, 512, JSON_THROW_ON_ERROR);

        return ['secret' => $decoded['secret'], 'headers' => $decoded['headers'], 'raw_body' => $decoded['raw_body']];
    }

    private function connector(callable $answer): WooCommerceConnector
    {
        $factory = new Factory;
        $factory->fake(function (Request $request) use ($answer) {
            $this->sent[] = $request;

            return $answer();
        });

        return new WooCommerceConnector(new WooCommerceClient($factory));
    }

    private function access(): ConnectionAccess
    {
        return new ConnectionAccess(new OutboundTarget('https://shop.example.test', 'shop.example.test', '93.184.216.34'), ['consumer_key' => 'ck_public-canary', 'consumer_secret' => 'cs_secret-canary-0123456789']);
    }
}
