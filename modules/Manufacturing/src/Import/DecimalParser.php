<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Import;

final class DecimalParser
{
    private const int MAX_WHOLE_DIGITS = 9;

    public static function parse(string $raw, int $scale): ParsedDecimal
    {
        $value = preg_replace('/[\s\x{00A0}\x{202F}]/u', '', $raw);

        if (! is_string($value) || preg_match('/^(\d+)(?:[.,](\d+))?$/', $value, $matches) !== 1) {
            return ParsedDecimal::failed('invalid_value');
        }

        $whole = ltrim($matches[1], '0');
        $fraction = $matches[2] ?? '';

        if (strlen($fraction) > $scale) {
            if (trim(substr($fraction, $scale), '0') !== '') {
                return ParsedDecimal::failed('quantity_precision');
            }

            $fraction = substr($fraction, 0, $scale);
        }

        if (strlen($whole) > self::MAX_WHOLE_DIGITS) {
            return ParsedDecimal::failed('quantity_too_large');
        }

        return ParsedDecimal::of((int) (($whole === '' ? '0' : $whole).str_pad($fraction, $scale, '0')));
    }
}
