<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;

final class WideMoneyAttribute
{
    private const int LEGACY_MIN = -2147483648;

    private const int LEGACY_MAX = 2147483647;

    /** @return Attribute<int, int> */
    public static function for(string $wideColumn, string $legacyColumn): Attribute
    {
        return Attribute::make(
            get: static fn (mixed $value, array $attributes): int => (int) ($attributes[$wideColumn] ?? $value ?? 0),
            set: static fn (int $value): array => [
                $wideColumn => $value,
                $legacyColumn => $value >= self::LEGACY_MIN && $value <= self::LEGACY_MAX ? $value : null,
            ],
        );
    }
}
