<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsWooCommerce\Tests;

use FountainTrade\ChannelsWooCommerce\Http\WooCommerceClient;
use FountainTrade\ChannelsWooCommerce\WooCommerceConnector;
use Illuminate\Http\Client\Factory;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class WooCommerceAuthorizeLinkTest extends TestCase
{
    private function connector(): WooCommerceConnector
    {
        return new WooCommerceConnector(new WooCommerceClient(new Factory));
    }

    public function test_the_authorize_url_carries_the_measured_parameters(): void
    {
        $url = $this->connector()->authorizeUrl('https://shop.example.test/', 'token-canary', 'https://app.example.com/callback', 'https://app.example.com/return');

        $this->assertStringStartsWith('https://shop.example.test/wc-auth/v1/authorize?', $url);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $this->assertSame('Vendolum', $query['app_name']);
        $this->assertSame('read_write', $query['scope']);
        $this->assertSame('token-canary', $query['user_id']);
        $this->assertSame('https://app.example.com/callback', $query['callback_url']);
        $this->assertSame('https://app.example.com/return', $query['return_url']);
    }

    public function test_the_measured_callback_body_yields_the_credentials(): void
    {
        $credentials = $this->connector()->credentialsFromCallback([
            'key_id' => 7,
            'user_id' => 'token',
            'consumer_key' => 'ck_0123456789abcdef0123',
            'consumer_secret' => 'cs_0123456789abcdef0123',
            'key_permissions' => 'read_write',
        ]);

        $this->assertSame(['consumer_key' => 'ck_0123456789abcdef0123', 'consumer_secret' => 'cs_0123456789abcdef0123'], $credentials);
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function badCallbacks(): array
    {
        $good = ['consumer_key' => 'ck_0123456789abcdef0123', 'consumer_secret' => 'cs_0123456789abcdef0123', 'key_permissions' => 'read_write'];

        return [
            'read only key' => [[...$good, 'key_permissions' => 'read']],
            'missing permissions' => [['consumer_key' => $good['consumer_key'], 'consumer_secret' => $good['consumer_secret']]],
            'wrong key prefix' => [[...$good, 'consumer_key' => 'xx_0123456789abcdef0123']],
            'wrong secret prefix' => [[...$good, 'consumer_secret' => 'ck_0123456789abcdef0123']],
            'array key' => [[...$good, 'consumer_key' => ['ck_0123456789abcdef0123']]],
            'short key' => [[...$good, 'consumer_key' => 'ck_short']],
            'empty' => [[]],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    #[DataProvider('badCallbacks')]
    public function test_a_malformed_or_weaker_callback_is_refused(array $payload): void
    {
        $this->assertNull($this->connector()->credentialsFromCallback($payload));
    }
}
