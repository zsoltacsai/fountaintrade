<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Import;

use FountainTrade\Inventory\Services\Quantity;

final class QuantityParser
{
    private const int SCALE = 3;

    private const int MAX_WHOLE_DIGITS = 9;

    public static function parse(string $raw): ParsedQuantity
    {
        $value = preg_replace('/[\s\x{00A0}\x{202F}]/u', '', $raw);

        if (! is_string($value) || preg_match('/^([+-]?)([\d.,]+)$/', $value, $matches) !== 1) {
            return ParsedQuantity::failed('invalid_value');
        }

        $negative = $matches[1] === '-';
        $split = self::split($matches[2]);

        if ($split === null) {
            return ParsedQuantity::failed('invalid_value');
        }

        [$whole, $fraction, $ambiguous] = $split;

        if (strlen($fraction) > self::SCALE) {
            if (trim(substr($fraction, self::SCALE), '0') !== '') {
                return ParsedQuantity::failed('quantity_precision');
            }

            $fraction = substr($fraction, 0, self::SCALE);
        }

        $whole = ltrim($whole, '0');

        if (strlen($whole) > self::MAX_WHOLE_DIGITS) {
            return ParsedQuantity::failed('quantity_too_large');
        }

        $millis = Quantity::toMillis(($whole === '' ? '0' : $whole).'.'.str_pad($fraction, self::SCALE, '0'));

        if ($negative && $millis !== 0) {
            return ParsedQuantity::failed('quantity_negative');
        }

        return ParsedQuantity::of($millis, $ambiguous);
    }

    /**
     * @return array{0: string, 1: string, 2: bool}|null
     */
    private static function split(string $body): ?array
    {
        $commas = substr_count($body, ',');
        $dots = substr_count($body, '.');

        if ($commas === 0 && $dots === 0) {
            return [$body, '', false];
        }

        if ($commas > 0 && $dots > 0) {
            $decimal = strrpos($body, ',') > strrpos($body, '.') ? ',' : '.';
            $grouping = $decimal === ',' ? '.' : ',';
            $position = (int) strrpos($body, $decimal);
            $whole = substr($body, 0, $position);
            $fraction = substr($body, $position + 1);

            if (substr_count($body, $decimal) !== 1 || $fraction === '' || ! self::grouped($whole, $grouping)) {
                return null;
            }

            return [str_replace($grouping, '', $whole), $fraction, false];
        }

        $separator = $commas > 0 ? ',' : '.';
        $count = $commas + $dots;

        if ($count > 1) {
            return self::grouped($body, $separator) ? [str_replace($separator, '', $body), '', false] : null;
        }

        [$whole, $fraction] = explode($separator, $body, 2);

        if ($fraction === '' || ! ctype_digit($fraction) || ($whole !== '' && ! ctype_digit($whole))) {
            return null;
        }

        return [$whole, $fraction, strlen($fraction) === self::SCALE && strlen($whole) >= 1 && strlen($whole) <= 3 && $whole[0] !== '0'];
    }

    private static function grouped(string $value, string $separator): bool
    {
        return preg_match('/^\d{1,3}(?:'.preg_quote($separator, '/').'\d{3})+$/', $value) === 1;
    }
}
