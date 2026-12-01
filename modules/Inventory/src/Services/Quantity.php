<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Services;

use FountainTrade\Inventory\Contracts\InvalidStockMovement;

final class Quantity
{
    private const int SCALE = 3;

    private const int MAX_MILLIS = 999_999_999_999;

    private const string PATTERN = '/^-?\d{1,9}(?:\.\d{1,3})?$/';

    public static function maxMillis(): int
    {
        return self::MAX_MILLIS;
    }

    public static function toMillis(string $quantity): int
    {
        $trimmed = trim($quantity);

        if (preg_match(self::PATTERN, $trimmed) !== 1) {
            throw InvalidStockMovement::malformedQuantity($quantity);
        }

        $negative = str_starts_with($trimmed, '-');
        $unsigned = ltrim($trimmed, '+-');
        [$whole, $fraction] = array_pad(explode('.', $unsigned, 2), 2, '');
        $fraction = str_pad(substr($fraction, 0, self::SCALE), self::SCALE, '0');
        $millis = (int) $whole * 1000 + (int) $fraction;

        return $negative ? -$millis : $millis;
    }

    public static function fromMillis(int $millis): string
    {
        $absolute = abs($millis);
        $sign = $millis < 0 ? '-' : '';

        return sprintf('%s%d.%03d', $sign, intdiv($absolute, 1000), $absolute % 1000);
    }
}
