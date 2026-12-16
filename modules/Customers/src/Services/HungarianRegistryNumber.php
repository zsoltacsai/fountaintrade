<?php

declare(strict_types=1);

namespace FountainTrade\Customers\Services;

final class HungarianRegistryNumber
{
    private const array WEIGHTS = [9, 7, 3, 1, 9, 7, 3];

    public static function isValid(string $digits): bool
    {
        if (preg_match('/^\d{8}$/', $digits) !== 1) {
            return false;
        }

        $sum = '0';

        foreach (self::WEIGHTS as $position => $weight) {
            $sum = bcadd($sum, bcmul((string) (int) $digits[$position], (string) $weight, 0), 0);
        }

        $expected = bcmod(bcsub('10', bcmod($sum, '10', 0), 0), '10', 0);

        return $expected === $digits[7];
    }

    public static function fromTaxNumberKey(string $key): ?string
    {
        if (preg_match('/^(\d{8})\d{3}$/', $key, $matches) === 1) {
            return $matches[1];
        }

        if (preg_match('/^HU(\d{8})$/', $key, $matches) === 1) {
            return $matches[1];
        }

        return null;
    }
}
