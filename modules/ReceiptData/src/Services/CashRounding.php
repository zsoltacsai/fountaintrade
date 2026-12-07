<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Services;

use FountainTrade\Pos\Contracts\PaymentMethod;

final readonly class CashRounding
{
    private const int STEP = 5;

    private const int ROUND_UP_FROM = 3;

    public static function payable(int $grossMinor, PaymentMethod $method): int
    {
        if ($method !== PaymentMethod::Cash) {
            return $grossMinor;
        }

        $magnitude = abs($grossMinor);
        $rounded = intdiv($magnitude, self::STEP) * self::STEP + ($magnitude % self::STEP >= self::ROUND_UP_FROM ? self::STEP : 0);

        return $grossMinor < 0 ? -$rounded : $rounded;
    }

    public static function difference(int $grossMinor, PaymentMethod $method): int
    {
        return self::payable($grossMinor, $method) - $grossMinor;
    }
}
