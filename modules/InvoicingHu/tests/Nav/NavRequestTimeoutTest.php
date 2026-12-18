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

    public function test_the_timeout_keeps_a_margin_over_the_measured_response_time_up_to_the_batch_size_cap(): void
    {
        $measuredBytes = 5_000_000;
        $measuredSeconds = 11.5;
        $margin = 1.75;

        for ($bytes = 262_144; $bytes <= 5 * 1_048_576; $bytes += 262_144) {
            $expected = $measuredSeconds * $bytes / $measuredBytes * $margin;
            $this->assertGreaterThanOrEqual($expected, NavClient::timeoutFor($bytes), $bytes.' bytes');
        }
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
        yield 'a batch of one hundred 20 line invoices (about 2.3 MiB)' => [2_374_630, 19];
        yield 'a batch of one hundred 100 line invoices (about 10 MiB)' => [10_400_000, 33];
        yield 'the cap' => [100 * 1_048_576, 60];
    }
}
