<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Exports;

final class CsvCell
{
    public static function safe(string|int|null $value): string
    {
        $text = (string) $value;

        if ($text !== '' && in_array($text[0], ['=', '+', '-', '@', "\t", "\r", "\n"], true)) {
            return "'".$text;
        }

        return $text;
    }
}
