<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Entitlements;

enum PlanSlug: string
{
    case Start = 'start';
    case Business = 'business';
    case Premium = 'premium';
    case Friend = 'friend';
    case Enterprise = 'enterprise';
    case Starter = 'starter';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $plan): string => $plan->value, self::cases());
    }
}
