<?php

declare(strict_types=1);

namespace FountainTrade\Import\Support;

final class CsvCell
{
    public static function neutralize(string $value): string
    {
        return $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$value : $value;
    }
}
