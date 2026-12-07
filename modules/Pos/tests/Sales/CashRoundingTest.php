<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Tests\Sales;

use FountainTrade\Pos\Contracts\PaymentMethod;
use FountainTrade\Pos\Sales\CashRounding;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CashRoundingTest extends TestCase
{
    /**
     * @return array<string, array{int, int}>
     */
    public static function lastDigits(): array
    {
        return [
            '0 stays' => [1270, 1270],
            '1 down' => [1271, 1270],
            '2 down' => [1272, 1270],
            '3 up' => [1273, 1275],
            '4 up' => [1274, 1275],
            '5 stays' => [1275, 1275],
            '6 down' => [1276, 1275],
            '7 down' => [1277, 1275],
            '8 up' => [1278, 1280],
            '9 up' => [1279, 1280],
            'zero' => [0, 0],
            'one forint' => [1, 0],
            'three forints' => [3, 5],
            'eight forints' => [8, 10],
        ];
    }

    #[DataProvider('lastDigits')]
    public function test_cash_amounts_round_to_the_nearest_five_forints(int $gross, int $expected): void
    {
        $this->assertSame($expected, CashRounding::payable($gross, 'HUF', PaymentMethod::Cash));
        $this->assertSame($expected - $gross, CashRounding::difference($gross, 'HUF', PaymentMethod::Cash));
    }

    #[DataProvider('lastDigits')]
    public function test_a_card_payment_is_never_rounded(int $gross, int $cashPayable): void
    {
        $this->assertSame($gross, CashRounding::payable($gross, 'HUF', PaymentMethod::Card));
        $this->assertSame(0, CashRounding::difference($gross, 'HUF', PaymentMethod::Card));
        $this->assertSame($cashPayable, CashRounding::payable($gross, 'HUF', PaymentMethod::Cash));
    }

    public function test_the_difference_never_exceeds_two_forints(): void
    {
        for ($gross = 0; $gross <= 2000; $gross++) {
            $this->assertLessThanOrEqual(2, abs(CashRounding::difference($gross, 'HUF', PaymentMethod::Cash)));
            $this->assertSame(0, CashRounding::payable($gross, 'HUF', PaymentMethod::Cash) % 5);
        }
    }

    public function test_negative_amounts_mirror_the_positive_rule(): void
    {
        $this->assertSame(-1275, CashRounding::payable(-1273, 'HUF', PaymentMethod::Cash));
        $this->assertSame(-1270, CashRounding::payable(-1272, 'HUF', PaymentMethod::Cash));
    }

    public function test_only_hungarian_forint_cash_is_rounded(): void
    {
        $this->assertSame(1273, CashRounding::payable(1273, 'EUR', PaymentMethod::Cash));
        $this->assertFalse(CashRounding::applies('EUR', PaymentMethod::Cash));
        $this->assertTrue(CashRounding::applies('huf', PaymentMethod::Cash));
    }
}
