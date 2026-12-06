<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Services;

final class BarcodeNormalizer
{
    public const int MIN_LENGTH = 4;

    public const int MAX_LENGTH = 32;

    private const array CHECKED_LENGTHS = [8, 12, 13, 14];

    public static function canonical(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }

        $compact = preg_replace('/[\s\x{00A0}\-]/u', '', trim($raw));

        if (! is_string($compact)) {
            return null;
        }

        if (preg_match('/^(\d+)[.,]0+$/', $compact, $matches) === 1) {
            $compact = $matches[1];
        }

        if (preg_match('/^\d+$/', $compact) !== 1) {
            return null;
        }

        $length = strlen($compact);

        return $length >= self::MIN_LENGTH && $length <= self::MAX_LENGTH ? $compact : null;
    }

    public static function key(string $canonical): string
    {
        return in_array(strlen($canonical), self::CHECKED_LENGTHS, true) ? str_pad($canonical, 14, '0', STR_PAD_LEFT) : $canonical;
    }

    public static function checksumValid(string $canonical): ?bool
    {
        $length = strlen($canonical);

        if (! in_array($length, self::CHECKED_LENGTHS, true)) {
            return null;
        }

        $sum = 0;

        for ($index = 0; $index < $length - 1; $index++) {
            $weight = (($length - 1 - $index) % 2 === 1) ? 3 : 1;
            $sum += (int) $canonical[$index] * $weight;
        }

        return ((10 - ($sum % 10)) % 10) === (int) $canonical[$length - 1];
    }

    /**
     * @return list<string>
     */
    public static function split(string $raw): array
    {
        $parts = preg_split('/[;,|\r\n\t]+/', $raw);

        if ($parts === false) {
            return [];
        }

        return array_values(array_filter(array_map('trim', $parts), static fn (string $part): bool => $part !== ''));
    }
}
