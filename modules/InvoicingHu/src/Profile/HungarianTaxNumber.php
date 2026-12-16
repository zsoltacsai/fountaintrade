<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Profile;

final class HungarianTaxNumber
{
    private const array WEIGHTS = [9, 7, 3, 1, 9, 7, 3];

    public const string FORMAT = 'tax_number_invalid_format';

    public const string CHECK_DIGIT = 'tax_number_invalid_check_digit';

    public static function normalize(string $taxNumber): ?string
    {
        $compact = trim($taxNumber);

        if (preg_match('/^(\d{8})-?([1-5])-?(\d{2})$/', $compact, $parts) !== 1) {
            return null;
        }

        return $parts[1].'-'.$parts[2].'-'.$parts[3];
    }

    public static function failure(string $taxNumber): ?string
    {
        $normalized = self::normalize($taxNumber);

        if ($normalized === null) {
            return self::FORMAT;
        }

        $digits = str_split(substr($normalized, 0, 8));
        $sum = 0;

        foreach (self::WEIGHTS as $index => $weight) {
            $sum += (int) $digits[$index] * $weight;
        }

        return (10 - $sum % 10) % 10 === (int) $digits[7] ? null : self::CHECK_DIGIT;
    }
}
