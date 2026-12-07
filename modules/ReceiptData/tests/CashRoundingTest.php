<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Tests;

use FountainTrade\Pos\Contracts\PaymentMethod;
use FountainTrade\ReceiptData\Services\CashRounding;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CashRoundingTest extends TestCase
{
    /**
     * @return array<string, array{0: int, 1: int}>
     */
    public static function cashAmounts(): array
    {
        return [
            'zero' => [0, 0],
            'last digit 0' => [1270, 1270],
            'last digit 1' => [1271, 1270],
            'last digit 2' => [1272, 1270],
            'last digit 3' => [1273, 1275],
            'last digit 4' => [1274, 1275],
            'last digit 5' => [1275, 1275],
            'last digit 6' => [1276, 1275],
            'last digit 7' => [1277, 1275],
            'last digit 8' => [1278, 1280],
            'last digit 9' => [1279, 1280],
            'one forint' => [1, 0],
            'two forints' => [2, 0],
            'three forints' => [3, 5],
            'eight forints' => [8, 10],
            'refund last digit 1' => [-1271, -1270],
            'refund last digit 2' => [-1272, -1270],
            'refund last digit 3' => [-1273, -1275],
            'refund last digit 4' => [-1274, -1275],
            'refund last digit 6' => [-1276, -1275],
            'refund last digit 7' => [-1277, -1275],
            'refund last digit 8' => [-1278, -1280],
            'refund last digit 9' => [-1279, -1280],
            'large amount' => [999_999_998, 1_000_000_000],
        ];
    }

    #[DataProvider('cashAmounts')]
    public function test_cash_is_rounded_to_five_forints_by_the_last_digit(int $gross, int $expected): void
    {
        $this->assertSame($expected, CashRounding::payable($gross, PaymentMethod::Cash));
        $this->assertSame($expected - $gross, CashRounding::difference($gross, PaymentMethod::Cash));
    }

    /**
     * @return array<string, array{0: int}>
     */
    public static function cardAmounts(): array
    {
        return array_map(static fn (array $row): array => [$row[0]], self::cashAmounts());
    }

    #[DataProvider('cardAmounts')]
    public function test_card_amounts_are_never_rounded(int $gross): void
    {
        $this->assertSame($gross, CashRounding::payable($gross, PaymentMethod::Card));
        $this->assertSame(0, CashRounding::difference($gross, PaymentMethod::Card));
    }

    public function test_the_rounding_difference_never_exceeds_two_forints_and_a_refund_mirrors_the_sale(): void
    {
        for ($gross = 0; $gross <= 200; $gross++) {
            $difference = CashRounding::difference($gross, PaymentMethod::Cash);

            $this->assertLessThanOrEqual(2, abs($difference));
            $this->assertSame(0, (($gross + $difference) % 5));
            $this->assertSame(-CashRounding::payable($gross, PaymentMethod::Cash), CashRounding::payable(-$gross, PaymentMethod::Cash));
        }
    }
}
