<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Returns;

use InvalidArgumentException;

final class QuantityMillis
{
    public static function toMillis(string $quantity): int
    {
        $normalized = str_replace(',', '.', trim($quantity));

        if (preg_match('/^(?:0|[1-9]\d{0,8})(?:\.(\d{1,3}))?$/', $normalized, $matches) !== 1) {
            throw new InvalidArgumentException('Invalid quantity format.');
        }

        $parts = explode('.', $normalized, 2);
        $whole = (int) $parts[0];
        $fraction = (int) str_pad($parts[1] ?? '', 3, '0');

        return ($whole * 1000) + $fraction;
    }

    public static function fromMillis(int $millis): string
    {
        $whole = intdiv($millis, 1000);
        $fraction = $millis % 1000;

        return sprintf('%d.%03d', $whole, $fraction);
    }
}
