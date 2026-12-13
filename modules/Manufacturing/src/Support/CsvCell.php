<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Support;

final class CsvCell
{
    public const string BYTE_ORDER_MARK = "\xEF\xBB\xBF";

    private const string FORMULA_PREFIX = '/^[\s\x00-\x1F\x{007F}\x{00A0}\x{1680}\x{2000}-\x{200F}\x{2028}-\x{202F}\x{205F}-\x{2064}\x{3000}\x{FEFF}]*[=+\-@]/u';

    public static function neutralize(mixed $value): string
    {
        $text = (string) ($value ?? '');

        if (preg_match(self::FORMULA_PREFIX, $text) === 1 || ($text !== '' && in_array($text[0], ["\t", "\r"], true))) {
            return "'".$text;
        }

        return $text;
    }
}
