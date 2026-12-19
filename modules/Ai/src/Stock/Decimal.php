<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Stock;

final class Decimal
{
    public static function add(string $left, string $right, int $scale = 3): string
    {
        return bcadd(self::number($left), self::number($right), $scale);
    }

    public static function subtract(string $left, string $right, int $scale = 3): string
    {
        return bcsub(self::number($left), self::number($right), $scale);
    }

    public static function multiply(string $left, string $right, int $scale = 3): string
    {
        return bcmul(self::number($left), self::number($right), $scale);
    }

    public static function divide(string $left, string $right, int $scale = 3): string
    {
        return bcdiv(self::number($left), self::number($right), $scale);
    }

    public static function compare(string $left, string $right, int $scale = 3): int
    {
        return bccomp(self::number($left), self::number($right), $scale);
    }

    /**
     * @return numeric-string
     */
    private static function number(string $value): string
    {
        return is_numeric($value) ? $value : '0';
    }
}
