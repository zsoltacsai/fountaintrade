<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Sales;

use FountainTrade\Pos\Contracts\PaymentMethod;

final readonly class CashRounding
{
    private const string CURRENCY = 'HUF';

    private const int STEP = 5;

    private const int ROUND_UP_FROM = 3;

    public static function applies(string $currencyCode, PaymentMethod $method): bool
    {
        return $method === PaymentMethod::Cash && strtoupper($currencyCode) === self::CURRENCY;
    }

    public static function payable(int $grossMinor, string $currencyCode, PaymentMethod $method): int
    {
        if (! self::applies($currencyCode, $method)) {
            return $grossMinor;
        }

        $magnitude = abs($grossMinor);
        $rounded = intdiv($magnitude, self::STEP) * self::STEP + ($magnitude % self::STEP >= self::ROUND_UP_FROM ? self::STEP : 0);

        return $grossMinor < 0 ? -$rounded : $rounded;
    }

    public static function difference(int $grossMinor, string $currencyCode, PaymentMethod $method): int
    {
        return self::payable($grossMinor, $currencyCode, $method) - $grossMinor;
    }
}
