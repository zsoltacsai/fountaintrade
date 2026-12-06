<?php

declare(strict_types=1);

namespace FountainTrade\Import\Parsing;

use Illuminate\Support\Str;

final class HeaderNormalizer
{
    public static function normalize(string $value): string
    {
        $ascii = Str::lower(Str::ascii(trim($value)));
        $spaced = preg_replace('/[^a-z0-9]+/', ' ', $ascii);

        return trim(is_string($spaced) ? $spaced : $ascii);
    }
}
