<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Sales;

use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use FountainTrade\Core\Contracts\Money\Currency;
use FountainTrade\Core\Contracts\Money\Money;
use FountainTrade\Pos\Contracts\InvalidSale;

final class AmountLimit
{
    public const int MAX_MINOR = 2147483647;

    public static function assertMajorFits(string $currency, string $major): void
    {
        try {
            $amount = BigDecimal::of(str_replace(',', '.', trim($major)));
        } catch (MathException) {
            throw InvalidSale::invalidLine();
        }

        if ($amount->abs()->isGreaterThan(BigDecimal::ofUnscaledValue(self::MAX_MINOR, Currency::of($currency)->fractionDigits))) {
            throw InvalidSale::amountOutOfRange();
        }
    }

    public static function assertProductFits(string $currency, string $unitPrice, string $quantity): void
    {
        try {
            $amount = BigDecimal::of(str_replace(',', '.', trim($unitPrice)))->multipliedBy(str_replace(',', '.', trim($quantity)));
        } catch (MathException) {
            throw InvalidSale::invalidLine();
        }

        self::assertMajorFits($currency, (string) $amount);
    }

    public static function assertMoneyFits(Money ...$amounts): void
    {
        foreach ($amounts as $amount) {
            if (abs($amount->minorAmount()) > self::MAX_MINOR) {
                throw InvalidSale::amountOutOfRange();
            }
        }
    }
}
