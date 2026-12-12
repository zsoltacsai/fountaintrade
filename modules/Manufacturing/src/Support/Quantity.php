<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Support;

use FountainTrade\Manufacturing\Contracts\InvalidProduction;

final class Quantity
{
    private const int SCALE = 1000;

    private const int MAX_MILLIS = 999_999_999_999;

    public static function toMillis(string $value): int
    {
        $normalized = str_replace(',', '.', trim($value));

        if (preg_match('/^(\d{1,9})(?:\.(\d{1,3}))?$/', $normalized, $parts) !== 1) {
            throw InvalidProduction::invalidQuantity($value);
        }

        $millis = ((int) $parts[1]) * self::SCALE + (int) str_pad($parts[2] ?? '', 3, '0');

        if ($millis > self::MAX_MILLIS) {
            throw InvalidProduction::amountTooLarge();
        }

        return $millis;
    }

    public static function fromMillis(int $millis): string
    {
        return sprintf('%d.%03d', intdiv($millis, self::SCALE), $millis % self::SCALE);
    }

    public static function ratioToTenThousandths(string $value): int
    {
        $normalized = str_replace(',', '.', trim($value));

        if (preg_match('/^(\d{1,5})(?:\.(\d{1,4}))?$/', $normalized, $parts) !== 1) {
            throw InvalidProduction::invalidQuantity($value);
        }

        return ((int) $parts[1]) * 10_000 + (int) str_pad($parts[2] ?? '', 4, '0');
    }

    public static function ratioFromTenThousandths(int $value): string
    {
        return sprintf('%d.%04d', intdiv($value, 10_000), $value % 10_000);
    }

    public static function shareToBasisPoints(string $value): int
    {
        $normalized = str_replace(',', '.', trim($value));

        if (preg_match('/^(\d{1,3})(?:\.(\d{1,2}))?$/', $normalized, $parts) !== 1) {
            throw InvalidProduction::invalidQuantity($value);
        }

        $basisPoints = ((int) $parts[1]) * 100 + (int) str_pad($parts[2] ?? '', 2, '0');

        if ($basisPoints > 10_000) {
            throw InvalidProduction::invalidQuantity($value);
        }

        return $basisPoints;
    }

    public static function percentToBasisPoints(string $value): int
    {
        $normalized = str_replace(',', '.', trim($value));

        if (preg_match('/^(\d{1,2})(?:\.(\d{1,2}))?$/', $normalized, $parts) !== 1) {
            throw InvalidProduction::invalidQuantity($value);
        }

        return ((int) $parts[1]) * 100 + (int) str_pad($parts[2] ?? '', 2, '0');
    }
}
