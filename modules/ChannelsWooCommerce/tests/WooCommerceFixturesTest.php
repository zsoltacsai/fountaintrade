<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsWooCommerce\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class WooCommerceFixturesTest extends TestCase
{
    private const string DIRECTORY = __DIR__.'/Fixtures/WooCommerceResponses';

    /**
     * @return iterable<string, array{string}>
     */
    public static function fixtures(): iterable
    {
        foreach (glob(self::DIRECTORY.'/*.json') ?: [] as $path) {
            yield basename($path) => [$path];
        }
    }

    public function test_the_fixture_set_is_present(): void
    {
        $names = array_map('basename', glob(self::DIRECTORY.'/*.json') ?: []);

        foreach (['order_processing.json', 'webhook_delivery_order_updated.json', 'products_batch_mixed.json', 'error_duplicate_sku.json', 'authorize_callback.json'] as $required) {
            $this->assertContains($required, $names);
        }
    }

    #[DataProvider('fixtures')]
    public function test_a_fixture_is_valid_json_without_secrets_or_real_hosts(string $path): void
    {
        $contents = (string) file_get_contents($path);

        $this->assertIsArray(json_decode($contents, true, 512, JSON_THROW_ON_ERROR));
        $this->assertDoesNotMatchRegularExpression('/c[ks]_[0-9a-f]{20,}/', $contents);
        $this->assertStringNotContainsString('localhost', $contents);
        $this->assertStringNotContainsString('sim-only', $contents);
        $this->assertDoesNotMatchRegularExpression('/@(?!example\.(invalid|test|com))[a-z0-9.-]+\.[a-z]{2,}/i', $contents);
    }

    public function test_the_webhook_fixture_carries_a_valid_signature_over_the_raw_body(): void
    {
        $fixture = json_decode((string) file_get_contents(self::DIRECTORY.'/webhook_delivery_order_updated.json'), true, 512, JSON_THROW_ON_ERROR);

        $expected = base64_encode(hash_hmac('sha256', $fixture['raw_body'], $fixture['secret'], true));

        $this->assertSame($expected, $fixture['headers']['x-wc-webhook-signature']);
        $this->assertArrayNotHasKey('x-wc-webhook-timestamp', $fixture['headers']);
    }

    public function test_the_order_fixture_follows_the_measured_money_and_time_shape(): void
    {
        $order = json_decode((string) file_get_contents(self::DIRECTORY.'/order_processing.json'), true, 512, JSON_THROW_ON_ERROR)['body'];

        $this->assertIsString($order['total']);
        $this->assertTrue($order['prices_include_tax']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}$/', $order['date_modified_gmt']);
        $this->assertArrayNotHasKey('etag', $order);
    }
}
