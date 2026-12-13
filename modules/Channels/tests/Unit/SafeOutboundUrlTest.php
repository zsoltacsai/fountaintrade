<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Tests\Unit;

use FountainTrade\Channels\Contracts\InvalidChannelOperation;
use FountainTrade\Channels\Security\SafeOutboundUrl;
use FountainTrade\Channels\Tests\Concerns\FakeHostResolver;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SafeOutboundUrlTest extends TestCase
{
    /**
     * @return array<string, array{string, list<string>}>
     */
    public static function blocked(): array
    {
        return [
            'http scheme' => ['http://shop.example.com', ['93.184.216.34']],
            'ftp scheme' => ['ftp://shop.example.com', ['93.184.216.34']],
            'custom port' => ['https://shop.example.com:8443', ['93.184.216.34']],
            'userinfo' => ['https://user:pass@shop.example.com', ['93.184.216.34']],
            'query' => ['https://shop.example.com/?a=1', ['93.184.216.34']],
            'fragment' => ['https://shop.example.com/#x', ['93.184.216.34']],
            'ip literal' => ['https://93.184.216.34', ['93.184.216.34']],
            'ipv6 literal' => ['https://[2606:4700::1111]', ['2606:4700::1111']],
            'unresolvable' => ['https://nowhere.example.com', []],
            'loopback' => ['https://shop.example.com', ['127.0.0.1']],
            'private 10' => ['https://shop.example.com', ['10.0.0.5']],
            'private 172' => ['https://shop.example.com', ['172.16.0.1']],
            'private 192' => ['https://shop.example.com', ['192.168.1.1']],
            'link local' => ['https://shop.example.com', ['169.254.169.254']],
            'cgnat' => ['https://shop.example.com', ['100.64.0.1']],
            'this network' => ['https://shop.example.com', ['0.0.0.0']],
            'multicast' => ['https://shop.example.com', ['224.0.0.1']],
            'ipv6 loopback' => ['https://shop.example.com', ['::1']],
            'ipv6 unique local' => ['https://shop.example.com', ['fd00::1']],
            'ipv6 link local' => ['https://shop.example.com', ['fe80::1']],
            'ipv4 mapped private' => ['https://shop.example.com', ['::ffff:10.0.0.1']],
            'one private among public' => ['https://shop.example.com', ['93.184.216.34', '10.0.0.1']],
            'control characters' => ["https://shop.example.com/a\r\nb", ['93.184.216.34']],
            'empty' => ['', []],
        ];
    }

    /**
     * @param  list<string>  $addresses
     */
    #[DataProvider('blocked')]
    public function test_unsafe_targets_are_rejected_with_one_identical_message(string $url, array $addresses): void
    {
        $guard = new SafeOutboundUrl(new FakeHostResolver(['shop.example.com' => $addresses]));

        try {
            $guard->target($url);
            $this->fail('The target was accepted.');
        } catch (InvalidChannelOperation $exception) {
            $this->assertSame('blocked_address', $exception->reason);
            $this->assertSame(InvalidChannelOperation::because('blocked_address')->getMessage(), $exception->getMessage());
        }
    }

    public function test_a_public_https_target_is_accepted_and_pinned(): void
    {
        $guard = new SafeOutboundUrl(new FakeHostResolver(['shop.example.com' => ['93.184.216.34']]));

        $target = $guard->target('https://Shop.Example.com/');

        $this->assertSame('shop.example.com', $target->host);
        $this->assertSame('93.184.216.34', $target->address);
        $this->assertFalse($target->requestOptions()['allow_redirects']);
        $this->assertTrue($target->requestOptions()['verify']);
    }
}
