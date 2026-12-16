<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Nav\Xml;

final class NavText
{
    public static function clean(string $value): string
    {
        if (! mb_check_encoding($value, 'UTF-8')) {
            $converted = mb_convert_encoding($value, 'UTF-8', 'UTF-8');
            $value = is_string($converted) ? $converted : '';
        }

        $stripped = preg_replace('/[^\P{Cc}\t\r\n]|[\p{Cs}\x{FFFE}\x{FFFF}]/u', '', $value) ?? '';
        $spaced = preg_replace('/[\s\x{2028}\x{2029}]+/u', ' ', $stripped) ?? '';

        return trim($spaced);
    }
}
