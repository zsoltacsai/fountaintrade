<?php

declare(strict_types=1);

namespace App\Exceptions;

final readonly class SupportAddress
{
    private const string PATTERN = '/\A[A-Za-z0-9]+(?:[._+-][A-Za-z0-9]+)*@(?:[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?\.)+[A-Za-z]{2,63}\z/D';

    public static function valid(mixed $value): ?string
    {
        if (! is_string($value) || strlen($value) > 254 || strlen(strstr($value, '@', true) ?: '') > 64) {
            return null;
        }

        return preg_match(self::PATTERN, $value) === 1 ? $value : null;
    }

    public static function mailto(string $address, string $subject): string
    {
        return 'mailto:'.str_replace('%40', '@', rawurlencode($address)).'?subject='.rawurlencode($subject);
    }
}
