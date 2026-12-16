<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsWooCommerce\Tests;

use Carbon\CarbonImmutable;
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

final class WooCommerceOrdersTest extends TestCase
{
    /**
     * @var list<Request>
     */
    private array $sent = [];

    public function test_an_order_is_mapped_with_minor_amounts_lines_and_vat_rates(): void
    {
        $order = $this->connector(fn () => Fixtures::response('order_processing'))->fetchOrder($this->access(), '16');

        $this->assertNotNull($order);
        $this->assertSame('16', $order->externalId);
        $this->assertSame('processing', $order->externalStatus);
        $this->assertSame('HUF', $order->currencyCode);
        $this->assertSame(7620, $order->grossTotalMinor);
        $this->assertSame(1620, $order->taxTotalMinor);
        $this->assertSame(6000, $order->netTotalMinor);
        $this->assertSame(1270, $order->shippingGrossMinor);
        $this->assertCount(3, $order->lines);
        $this->assertSame(['product', '10', 'SIM-001', '2', 2000, 540, 2540, 2700], [$order->lines[0]->kind, $order->lines[0]->externalProductId, $order->lines[0]->sku, $order->lines[0]->quantity, $order->lines[0]->lineNetMinor, $order->lines[0]->lineTaxMinor, $order->lines[0]->lineGrossMinor, $order->lines[0]->vatRateBasisPoints]);
        $this->assertSame('14', $order->lines[1]->externalProductId);
        $this->assertSame('fee', $order->lines[2]->kind);
        $this->assertSame('2026-12-13T05:58:27+00:00', $order->modifiedAt->toIso8601String());
        $this->assertNotNull($order->paidAt);
        $this->assertSame('Sim note', $order->buyerNote);
    }

    public function test_a_quantity_that_is_not_positive_or_not_a_number_is_mapped_to_zero(): void
    {
        foreach ([-3, 0, 'abc', 2000000, '1.00001'] as $quantity) {
            $fixture = Fixtures::load('order_processing');
            $fixture['body']['line_items'][0]['quantity'] = $quantity;
            $order = $this->connector(static fn () => Factory::response($fixture['body'], 200))->fetchOrder($this->access(), '16');

            $this->assertNotNull($order);
            $this->assertSame('0', $order->lines[0]->quantity, 'Quantity '.var_export($quantity, true));
        }
    }

    public function test_the_buyer_snapshot_is_minimised(): void
    {
        $order = $this->connector(fn () => Fixtures::response('order_processing'))->fetchOrder($this->access(), '16');

        $this->assertNotNull($order);
        $this->assertSame('buyer@example.invalid', $order->buyer['billing_email']);
        $this->assertArrayNotHasKey('shipping_email', $order->buyer);
        $this->assertStringNotContainsString('127.0.0.1', (string) json_encode($order->buyer));
        $this->assertStringNotContainsString('WP CLI', (string) json_encode($order->buyer));
    }

    public function test_a_missing_order_returns_null_and_a_bad_id_is_not_requested(): void
    {
        $connector = $this->connector(static fn () => Factory::response(['code' => 'woocommerce_rest_shop_order_invalid_id'], 404));

        $this->assertNull($connector->fetchOrder($this->access(), '999'));
        $this->assertNull($connector->fetchOrder($this->access(), '../products'));
        $this->assertCount(1, $this->sent);
    }

    public function test_an_unreadable_order_is_an_invalid_response(): void
    {
        $connector = $this->connector(static fn () => Factory::response(['id' => 5, 'status' => 'processing', 'currency' => 'HUF', 'total' => 'abc'], 200));

        try {
            $connector->fetchOrder($this->access(), '5');
            $this->fail('A malformed order was accepted.');
        } catch (ConnectorFailure $failure) {
            $this->assertSame(ConnectorFailureReason::InvalidResponse, $failure->reason);
        }
    }

    public function test_the_list_asks_for_modified_orders_in_ascending_order_and_pages_by_number(): void
    {
        $connector = $this->connector(fn () => Fixtures::response('orders_page'));

        $page = $connector->listOrdersModifiedSince($this->access(), CarbonImmutable::parse('2026-12-13 05:00:00'), null, 500);

        $this->assertCount(1, $page->items);
        $this->assertNull($page->nextCursor);
        $url = $this->sent[0]->url();
        $this->assertStringContainsString('modified_after=2026-12-13T05%3A00%3A00', $url);
        $this->assertStringContainsString('dates_are_gmt=true', $url);
        $this->assertStringContainsString('orderby=modified', $url);
        $this->assertStringContainsString('order=asc', $url);
        $this->assertStringContainsString('per_page=100', $url);
    }

    public function test_a_hostile_cursor_is_rejected(): void
    {
        $connector = $this->connector(fn () => Fixtures::response('orders_page'));

        $this->expectException(ConnectorFailure::class);

        $connector->listOrdersModifiedSince($this->access(), CarbonImmutable::now(), '1&status=trash', 10);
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
