<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Privacy;

enum ConsentCategory: string
{
    case Necessary = 'necessary';
    case Analytics = 'analytics';
    case Marketing = 'marketing';

    /**
     * @return list<self>
     */
    public static function optional(): array
    {
        return [self::Analytics, self::Marketing];
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $category): string => $category->value, self::cases());
    }
}
