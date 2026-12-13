<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts;

final class NavSoftwareIdentifier
{
    public const string PLACEHOLDER = 'FOUNTAINTRADE-2000';

    private const string PATTERN = '/^[0-9A-Z\-]{18}$/D';

    public static function isWellFormed(mixed $value): bool
    {
        return is_string($value) && preg_match(self::PATTERN, $value) === 1;
    }

    public static function isPlaceholder(mixed $value): bool
    {
        return $value === self::PLACEHOLDER;
    }
}
