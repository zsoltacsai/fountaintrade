<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Tests\Nav;

use FountainTrade\InvoicingHu\Nav\NavClient;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class NavRequestTimeoutTest extends TestCase
{
    #[DataProvider('sizes')]
    public function test_the_timeout_grows_with_the_request_size_up_to_the_cap(int $bytes, int $seconds): void
    {
        $this->assertSame($seconds, NavClient::timeoutFor($bytes));
    }

    /**
     * @return iterable<string, array{int, int}>
     */
    public static function sizes(): iterable
    {
        yield 'empty request' => [0, 15];
        yield 'negative size' => [-1, 15];
        yield 'a typical invoice' => [40_000, 15];
        yield 'just under a mebibyte' => [1_048_575, 15];
        yield 'one mebibyte' => [1_048_576, 17];
        yield 'a 5000 line request of about 10 MiB' => [10 * 1_048_576, 35];
        yield 'the cap' => [100 * 1_048_576, 60];
    }
}
