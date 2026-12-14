<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsWooCommerce\Tests\Support;

use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Factory;

final class Fixtures
{
    /**
     * @return array{status: int, body: mixed, headers: array<string, string>}
     */
    public static function load(string $name): array
    {
        $decoded = json_decode((string) file_get_contents(__DIR__.'/../Fixtures/WooCommerceResponses/'.$name.'.json'), true, 512, JSON_THROW_ON_ERROR);

        return ['status' => $decoded['status'], 'body' => $decoded['body'], 'headers' => $decoded['headers'] ?? []];
    }

    public static function response(string $name): PromiseInterface
    {
        $fixture = self::load($name);

        return Factory::response($fixture['body'], $fixture['status'], $fixture['headers']);
    }
}
