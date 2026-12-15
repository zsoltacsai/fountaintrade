<?php

declare(strict_types=1);

namespace FountainTrade\Customers\Services;

final class LikePattern
{
    public static function contains(string $term): string
    {
        return '%'.addcslashes($term, '\\%_').'%';
    }
}
