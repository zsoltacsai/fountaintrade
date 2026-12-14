<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Numbering;

final class OwnNumberFormat
{
    public const string DEFAULT_PATTERN = '{prefix}-{year}-{sequence}';

    public const int DEFAULT_WIDTH = 6;

    public const int MAX_WIDTH = 9;

    private const string PATTERN_SHAPE = '/^(?:\{prefix\}|\{year\}|\{sequence\}|[-\/.])+$/D';

    public static function validPattern(string $pattern): bool
    {
        return mb_strlen($pattern) <= 64
            && preg_match(self::PATTERN_SHAPE, $pattern) === 1
            && substr_count($pattern, '{sequence}') === 1
            && substr_count($pattern, '{prefix}') === 1
            && substr_count($pattern, '{year}') <= 1;
    }

    public static function validPrefix(string $prefix): bool
    {
        return preg_match('/^[A-Za-z0-9]{1,16}$/D', $prefix) === 1;
    }

    public static function usesYear(string $pattern): bool
    {
        return str_contains($pattern, '{year}');
    }

    public static function render(string $pattern, string $prefix, ?int $year, int $sequence, int $width): string
    {
        return strtr($pattern, [
            '{prefix}' => $prefix,
            '{year}' => $year === null ? '' : (string) $year,
            '{sequence}' => str_pad((string) $sequence, $width, '0', STR_PAD_LEFT),
        ]);
    }

    public static function largestSequence(int $width): int
    {
        return (int) (10 ** min(self::MAX_WIDTH, max(1, $width))) - 1;
    }
}
