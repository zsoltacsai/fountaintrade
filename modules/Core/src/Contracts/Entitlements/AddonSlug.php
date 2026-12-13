<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Entitlements;

enum AddonSlug: string
{
    case Marketplace = 'marketplace';
    case Ai = 'ai';
    case Manufacturing = 'manufacturing';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $addon): string => $addon->value, self::cases());
    }
}
