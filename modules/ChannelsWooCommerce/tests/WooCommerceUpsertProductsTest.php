<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsWooCommerce\Tests;

use Carbon\CarbonImmutable;
use FountainTrade\Channels\Contracts\ConnectionAccess;
use FountainTrade\Channels\Contracts\ConnectorFailure;
use FountainTrade\Channels\Contracts\InvalidChannelOperation;
use FountainTrade\Channels\Contracts\OutboundImage;
use FountainTrade\Channels\Contracts\OutboundProduct;
use FountainTrade\Channels\Contracts\OutboundTarget;
use FountainTrade\Channels\Contracts\PushStatus;
use FountainTrade\ChannelsWooCommerce\Http\WooCommerceClient;
use FountainTrade\ChannelsWooCommerce\WooCommerceConnector;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Tests\TestCase;

final class WooCommerceUpsertProductsTest extends TestCase
{
    /**
     * @var list<Request>
     */
    private array $sent = [];

    public function test_a_new_product_is_created_as_a_draft_with_our_key_in_one_batch_call(): void
    {
        $connector = $this->connector(fn (Request $request) => str_contains($request->url(), 'products/batch')
            ? Factory::response(['create' => [['id' => 501]]], 200)
            : Factory::response([], 200));

        $result = $connector->upsertProducts($this->access(), [$this->product('key-1', null, 'SKU-1')]);

        $this->assertSame(PushStatus::Ok, $result->resultFor('key-1')?->status);
        $this->assertSame('501', $result->resultFor('key-1')->externalId);
        $batch = array_values(array_filter($this->sent, static fn (Request $request): bool => str_ends_with($request->url(), '/products/batch')));
        $this->assertCount(1, $batch);
        $row = $batch[0]->data()['create'][0];
        $this->assertSame('draft', $row['status']);
        $this->assertSame('simple', $row['type']);
        $this->assertSame('SKU-1', $row['sku']);
        $this->assertSame('1300', $row['regular_price']);
        $this->assertSame(4, $row['stock_quantity']);
        $this->assertSame([['key' => '_ft_publish_key', 'value' => 'key-1']], $row['meta_data']);
    }

    public function test_a_product_already_in_the_store_with_our_key_is_taken_over_without_a_second_create(): void
    {
        $connector = $this->connector(fn (Request $request) => Factory::response([['id' => 77, 'sku' => 'SKU-1', 'meta_data' => [['key' => '_ft_publish_key', 'value' => 'key-1']]]], 200));

        $result = $connector->upsertProducts($this->access(), [$this->product('key-1', null, 'SKU-1')]);

        $this->assertSame('77', $result->resultFor('key-1')?->externalId);
        $this->assertCount(1, $this->sent);
        $this->assertSame('GET', $this->sent[0]->method());
    }

    public function test_a_sku_held_by_a_product_without_our_key_is_reported_and_nothing_is_created(): void
    {
        $connector = $this->connector(fn (Request $request) => Factory::response([['id' => 78, 'sku' => 'SKU-1', 'meta_data' => []]], 200));

        $result = $connector->upsertProducts($this->access(), [$this->product('key-1', null, 'SKU-1')]);

        $this->assertSame(PushStatus::Rejected, $result->resultFor('key-1')?->status);
        $this->assertSame('sku_taken', $result->resultFor('key-1')->errorCode);
        $this->assertCount(1, $this->sent);
    }

    public function test_several_products_with_the_same_sku_are_ambiguous(): void
    {
        $connector = $this->connector(fn (Request $request) => Factory::response([['id' => 1, 'sku' => 'SKU-1'], ['id' => 2, 'sku' => 'SKU-1']], 200));

        $result = $connector->upsertProducts($this->access(), [$this->product('key-1', null, 'SKU-1')]);

        $this->assertSame('sku_ambiguous', $result->resultFor('key-1')?->errorCode);
    }

    public function test_a_full_page_of_matching_products_is_ambiguous_even_if_the_store_ignored_the_limit(): void
    {
        $rows = array_map(static fn (int $id): array => ['id' => $id, 'sku' => 'SKU-1', 'meta_data' => $id === 1 ? [['key' => '_ft_publish_key', 'value' => 'key-1']] : []], range(1, 6));
        $connector = $this->connector(fn (Request $request) => Factory::response($rows, 200));

        $result = $connector->upsertProducts($this->access(), [$this->product('key-1', null, 'SKU-1')]);

        $this->assertSame(PushStatus::Rejected, $result->resultFor('key-1')?->status);
        $this->assertSame('sku_ambiguous', $result->resultFor('key-1')->errorCode);
        $this->assertCount(1, $this->sent);
    }

    public function test_a_lookup_that_fills_the_requested_page_is_never_decided_on_a_partial_list(): void
    {
        $rows = array_map(static fn (int $id): array => ['id' => $id, 'sku' => 'SKU-1'], range(1, 5));
        $connector = $this->connector(fn (Request $request) => Factory::response($rows, 200));

        $result = $connector->upsertProducts($this->access(), [$this->product('key-1', null, 'SKU-1')]);

        $this->assertSame('sku_ambiguous', $result->resultFor('key-1')?->errorCode);
    }

    public function test_a_known_product_is_updated_in_place_and_a_taken_sku_is_a_conflict(): void
    {
        $connector = $this->connector(fn (Request $request) => Factory::response(['update' => [
            ['id' => 11, 'sku' => 'SKU-A'],
            ['id' => 12, 'error' => ['code' => 'product_invalid_sku', 'message' => 'x', 'data' => ['status' => 400]]],
            ['id' => 13, 'error' => ['code' => 'woocommerce_rest_product_invalid_id', 'message' => 'x', 'data' => ['status' => 400]]],
        ]], 200));

        $result = $connector->upsertProducts($this->access(), [
            $this->product('key-a', '11', 'SKU-A'),
            $this->product('key-b', '12', 'SKU-B'),
            $this->product('key-c', '13', 'SKU-C'),
        ]);

        $this->assertSame(PushStatus::Ok, $result->resultFor('key-a')?->status);
        $this->assertSame('sku_conflict', $result->resultFor('key-b')?->errorCode);
        $this->assertSame('remote_missing', $result->resultFor('key-c')?->errorCode);
        $this->assertCount(1, $this->sent);
        $update = $this->sent[0]->data()['update'];
        $this->assertSame(11, $update[0]['id']);
        $this->assertArrayNotHasKey('status', $update[0]);
        $this->assertArrayNotHasKey('create', $this->sent[0]->data());
    }

    public function test_an_invalid_product_is_rejected_without_a_call_and_an_oversized_batch_is_refused(): void
    {
        $connector = $this->connector(fn (Request $request) => Factory::response([], 200));

        $result = $connector->upsertProducts($this->access(), [new OutboundProduct('key-1', null, 'SKU-1', 'Name', null, 100, 'HUF', 'abc')]);

        $this->assertSame('invalid_product', $result->resultFor('key-1')?->errorCode);
        $this->assertSame([], $this->sent);

        $this->expectException(InvalidChannelOperation::class);
        $connector->upsertProducts($this->access(), array_fill(0, 101, $this->product('key-1', null, 'SKU-1')));
    }

    public function test_a_missing_answer_for_a_created_product_is_retried_not_lost(): void
    {
        $connector = $this->connector(fn (Request $request) => str_contains($request->url(), 'products/batch')
            ? Factory::response(['create' => []], 200)
            : Factory::response([], 200));

        $result = $connector->upsertProducts($this->access(), [$this->product('key-1', null, 'SKU-1')]);

        $this->assertSame(PushStatus::Retryable, $result->resultFor('key-1')?->status);
    }

    public function test_an_image_url_goes_out_only_on_creation_and_an_expired_one_is_left_out(): void
    {
        $connector = $this->connector(fn (Request $request) => str_contains($request->url(), 'products/batch')
            ? Factory::response(['create' => [['id' => 501], ['id' => 502]], 'update' => [['id' => 9]]], 200)
            : Factory::response([], 200));
        $fresh = new OutboundImage('https://app.example.com/img?signature=canary-image-sig', CarbonImmutable::now()->addMinutes(5), 'v1');
        $stale = new OutboundImage('https://app.example.com/img?signature=canary-stale-sig', CarbonImmutable::now()->subMinute(), 'v1');

        $connector->upsertProducts($this->access(), [
            new OutboundProduct('key-1', null, 'SKU-1', 'Name', null, 1300, 'HUF', '4', true, $fresh),
            new OutboundProduct('key-2', null, 'SKU-2', 'Name', null, 1300, 'HUF', '4', true, $stale),
            new OutboundProduct('key-3', '9', 'SKU-3', 'Name', null, 1300, 'HUF', '4', true, $fresh),
        ]);

        $batch = array_values(array_filter($this->sent, static fn (Request $request): bool => str_ends_with($request->url(), '/products/batch')))[0]->data();
        $this->assertSame([['src' => 'https://app.example.com/img?signature=canary-image-sig']], $batch['create'][0]['images']);
        $this->assertArrayNotHasKey('images', $batch['create'][1]);
        $this->assertArrayNotHasKey('images', $batch['update'][0]);
    }

    public function test_a_store_side_image_failure_is_a_rejection_without_the_url_or_the_response_body(): void
    {
        $connector = $this->connector(fn (Request $request) => str_contains($request->url(), 'products/batch')
            ? Factory::response(['create' => [['error' => ['code' => 'woocommerce_product_image_upload_error', 'message' => 'Error getting remote image https://app.example.com/img?signature=canary-image-sig']]]], 200)
            : Factory::response([], 200));

        $result = $connector->upsertProducts($this->access(), [
            new OutboundProduct('key-1', null, 'SKU-1', 'Name', null, 1300, 'HUF', '4', true, new OutboundImage('https://app.example.com/img?signature=canary-image-sig', CarbonImmutable::now()->addMinutes(5), 'v1')),
        ]);

        $this->assertSame(PushStatus::Rejected, $result->resultFor('key-1')?->status);
        $this->assertSame('image_rejected', $result->resultFor('key-1')->errorCode);
        $this->assertStringNotContainsString('canary-image-sig', serialize($result));
    }

    public function test_a_retry_after_a_lost_create_response_takes_the_store_product_over_and_sends_no_second_image(): void
    {
        $created = false;
        $connector = $this->connector(function (Request $request) use (&$created) {
            if (str_ends_with($request->url(), '/products/batch')) {
                $created = true;

                throw new ConnectionException('timeout');
            }

            return Factory::response($created ? [['id' => 77, 'sku' => 'SKU-1', 'meta_data' => [['key' => '_ft_publish_key', 'value' => 'key-1']]]] : [], 200);
        });
        $item = new OutboundProduct('key-1', null, 'SKU-1', 'Name', null, 1300, 'HUF', '4', true, new OutboundImage('https://app.example.com/img?signature=canary-image-sig', CarbonImmutable::now()->addMinutes(5), 'v1'));

        try {
            $connector->upsertProducts($this->access(), [$item]);
            $this->fail('The lost response did not surface.');
        } catch (ConnectorFailure) {
        }

        $result = $connector->upsertProducts($this->access(), [$item]);

        $this->assertSame('77', $result->resultFor('key-1')?->externalId);
        $batches = array_values(array_filter($this->sent, static fn (Request $request): bool => str_ends_with($request->url(), '/products/batch')));
        $this->assertCount(1, $batches);
        $last = end($this->sent);
        $this->assertInstanceOf(Request::class, $last);
        $this->assertSame('GET', $last->method());
    }

    private function product(string $key, ?string $externalId, string $sku): OutboundProduct
    {
        return new OutboundProduct($key, $externalId, $sku, 'Name '.$sku, 'Description', 1300, 'HUF', '4');
    }

    private function connector(callable $answer): WooCommerceConnector
    {
        $factory = new Factory;
        $factory->fake(function (Request $request) use ($answer) {
            $this->sent[] = $request;

            return $answer($request);
        });

        return new WooCommerceConnector(new WooCommerceClient($factory));
    }

    private function access(): ConnectionAccess
    {
        return new ConnectionAccess(new OutboundTarget('https://shop.example.test', 'shop.example.test', '93.184.216.34'), ['consumer_key' => 'ck_public-canary', 'consumer_secret' => 'cs_secret-canary-0123456789']);
    }
}
