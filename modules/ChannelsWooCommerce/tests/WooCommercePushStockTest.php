<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsWooCommerce\Tests;

use FountainTrade\Channels\Contracts\ConnectionAccess;
use FountainTrade\Channels\Contracts\ConnectorFailure;
use FountainTrade\Channels\Contracts\ConnectorFailureReason;
use FountainTrade\Channels\Contracts\InvalidChannelOperation;
use FountainTrade\Channels\Contracts\OutboundPrice;
use FountainTrade\Channels\Contracts\OutboundStock;
use FountainTrade\Channels\Contracts\OutboundTarget;
use FountainTrade\Channels\Contracts\PriceBasis;
use FountainTrade\Channels\Contracts\PushStatus;
use FountainTrade\ChannelsWooCommerce\Http\WooCommerceClient;
use FountainTrade\ChannelsWooCommerce\Tests\Support\Fixtures;
use FountainTrade\ChannelsWooCommerce\WooCommerceConnector;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Tests\TestCase;

final class WooCommercePushStockTest extends TestCase
{
    /**
     * @var list<Request>
     */
    private array $sent = [];

    public function test_products_are_written_in_one_batch_call_with_integer_quantities(): void
    {
        $connector = $this->connector(fn () => Fixtures::response('products_batch_mixed'));

        $result = $connector->pushStock($this->access(), [
            new OutboundStock('99999', '4'),
            new OutboundStock('10', '11'),
            new OutboundStock('11', '3'),
        ]);

        $this->assertCount(1, $this->sent);
        $this->assertSame('POST', $this->sent[0]->method());
        $this->assertStringEndsWith('/wp-json/wc/v3/products/batch', $this->sent[0]->url());
        $this->assertSame(
            ['update' => [['id' => 99999, 'stock_quantity' => 4], ['id' => 10, 'stock_quantity' => 11], ['id' => 11, 'stock_quantity' => 3]]],
            $this->sent[0]->data(),
        );
        $this->assertSame(PushStatus::Ok, $result->resultFor('10')?->status);
        $this->assertSame('remote_missing', $result->resultFor('99999')?->errorCode);
    }

    public function test_variations_go_to_the_variation_batch_of_their_parent(): void
    {
        $connector = $this->connector(fn () => Fixtures::response('variations_batch_mixed'));

        $result = $connector->pushStock($this->access(), [
            new OutboundStock('14', '6', '13'),
            new OutboundStock('15', '2', '13'),
            new OutboundStock('999', '1', '13'),
        ]);

        $this->assertCount(1, $this->sent);
        $this->assertStringEndsWith('/wp-json/wc/v3/products/13/variations/batch', $this->sent[0]->url());
        $this->assertSame(PushStatus::Ok, $result->resultFor('14')?->status);
        $this->assertSame(PushStatus::Ok, $result->resultFor('15')?->status);
        $this->assertSame('remote_missing', $result->resultFor('999')?->errorCode);
    }

    public function test_a_product_without_stock_management_is_reported_not_silently_accepted(): void
    {
        $connector = $this->connector(fn () => Factory::response(['update' => [['id' => 10, 'manage_stock' => false, 'stock_quantity' => null]]], 200));

        $result = $connector->pushStock($this->access(), [new OutboundStock('10', '5')]);

        $this->assertSame(PushStatus::Rejected, $result->resultFor('10')?->status);
        $this->assertSame('stock_not_managed', $result->resultFor('10')->errorCode);
    }

    public function test_a_decimal_or_oversized_quantity_never_reaches_the_store(): void
    {
        $connector = $this->connector(fn () => Fixtures::response('products_batch_mixed'));

        $result = $connector->pushStock($this->access(), [new OutboundStock('10', '4.5'), new OutboundStock('11', '1234567890'), new OutboundStock('12', '-1')]);

        $this->assertSame([], $this->sent);
        $this->assertSame('invalid_quantity', $result->resultFor('10')?->errorCode);
        $this->assertSame('invalid_quantity', $result->resultFor('11')?->errorCode);
        $this->assertSame('invalid_quantity', $result->resultFor('12')?->errorCode);
    }

    public function test_an_item_the_store_did_not_answer_is_retryable(): void
    {
        $connector = $this->connector(fn () => Factory::response(['update' => []], 200));

        $result = $connector->pushStock($this->access(), [new OutboundStock('10', '5')]);

        $this->assertSame(PushStatus::Retryable, $result->resultFor('10')?->status);
    }

    public function test_more_items_than_the_batch_size_are_refused(): void
    {
        $connector = $this->connector(fn () => Fixtures::response('products_batch_mixed'));
        $items = array_map(static fn (int $id): OutboundStock => new OutboundStock((string) $id, '1'), range(1, 101));

        try {
            $connector->pushStock($this->access(), $items);
            $this->fail('A batch over the limit was sent.');
        } catch (InvalidChannelOperation $exception) {
            $this->assertSame('batch_too_large', $exception->reason);
            $this->assertSame([], $this->sent);
        }
    }

    public function test_a_throttled_store_reports_retry_after(): void
    {
        $connector = $this->connector(fn () => Factory::response('', 429, ['Retry-After' => '60']));

        try {
            $connector->pushStock($this->access(), [new OutboundStock('10', '5')]);
            $this->fail('The throttling was not reported.');
        } catch (ConnectorFailure $failure) {
            $this->assertSame(ConnectorFailureReason::RateLimited, $failure->reason);
            $this->assertSame(60, $failure->retryAfterSeconds);
        }
    }

    public function test_an_unauthorized_write_key_is_reported_without_the_secret(): void
    {
        $connector = $this->connector(fn () => Fixtures::response('error_write_permission'));

        try {
            $connector->pushStock($this->access(), [new OutboundStock('10', '5')]);
            $this->fail('The refusal was not reported.');
        } catch (ConnectorFailure $failure) {
            $this->assertContains($failure->reason, [ConnectorFailureReason::Unauthorized, ConnectorFailureReason::Forbidden]);
            $this->assertStringNotContainsString('cs_secret-canary', $failure->getMessage().$failure->getTraceAsString());
        }
    }

    public function test_prices_are_written_as_regular_prices_in_decimal_strings(): void
    {
        $connector = $this->connector(fn () => Fixtures::response('products_batch_mixed'));

        $result = $connector->pushPrices($this->access(), [
            new OutboundPrice('10', 1300, 'HUF', PriceBasis::Gross),
            new OutboundPrice('11', 1250, 'EUR', PriceBasis::Net),
            new OutboundPrice('99999', 5, 'EUR', PriceBasis::Net),
        ]);

        $this->assertCount(1, $this->sent);
        $this->assertStringEndsWith('/wp-json/wc/v3/products/batch', $this->sent[0]->url());
        $this->assertSame(
            ['update' => [['id' => 10, 'regular_price' => '1300'], ['id' => 11, 'regular_price' => '12.50'], ['id' => 99999, 'regular_price' => '0.05']]],
            $this->sent[0]->data(),
        );
        $this->assertSame(PushStatus::Ok, $result->resultFor('10')?->status);
        $this->assertSame('rejected', $result->resultFor('11')?->errorCode);
        $this->assertSame('remote_missing', $result->resultFor('99999')?->errorCode);
    }

    public function test_variation_prices_go_to_the_variation_batch_and_never_touch_the_sale_price(): void
    {
        $connector = $this->connector(fn () => Fixtures::response('variations_batch_mixed'));

        $result = $connector->pushPrices($this->access(), [new OutboundPrice('14', 990, 'HUF', PriceBasis::Gross, '13')]);

        $this->assertStringEndsWith('/wp-json/wc/v3/products/13/variations/batch', $this->sent[0]->url());
        $this->assertSame(['update' => [['id' => 14, 'regular_price' => '990']]], $this->sent[0]->data());
        $this->assertArrayNotHasKey('sale_price', $this->sent[0]->data()['update'][0]);
        $this->assertSame(PushStatus::Ok, $result->resultFor('14')?->status);
    }

    public function test_an_invalid_price_never_reaches_the_store(): void
    {
        $connector = $this->connector(fn () => Fixtures::response('products_batch_mixed'));

        $result = $connector->pushPrices($this->access(), [
            new OutboundPrice('10', -1, 'HUF', PriceBasis::Gross),
            new OutboundPrice('11', 1, 'hu', PriceBasis::Gross),
        ]);

        $this->assertSame([], $this->sent);
        $this->assertSame('invalid_price', $result->resultFor('10')?->errorCode);
        $this->assertSame('invalid_price', $result->resultFor('11')?->errorCode);
    }

    public function test_more_prices_than_the_batch_size_are_refused(): void
    {
        $connector = $this->connector(fn () => Fixtures::response('products_batch_mixed'));
        $items = array_map(static fn (int $id): OutboundPrice => new OutboundPrice((string) $id, 1, 'HUF', PriceBasis::Gross), range(1, 101));

        $this->expectException(InvalidChannelOperation::class);
        $connector->pushPrices($this->access(), $items);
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
