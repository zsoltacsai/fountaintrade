<?php

declare(strict_types=1);

namespace FountainTrade\Import\Parsing;

use FountainTrade\Core\Contracts\Import\ImportField;
use FountainTrade\Core\Contracts\Import\ImportFieldType;

final class ValueParser
{
    private const array TRUE_VALUES = ['1', 'true', 'yes', 'y', 'igen', 'i', 'x', 'aktiv', 'active', 'on'];

    private const array FALSE_VALUES = ['0', 'false', 'no', 'n', 'nem', 'inaktiv', 'inactive', 'off'];

    public function parse(ImportField $field, string $raw, bool $numericCell = false, bool $date1904 = false): ParsedValue
    {
        $cleaned = trim(str_replace(["\0", "\u{FEFF}"], '', $raw));

        if ($cleaned === '') {
            return ParsedValue::of(null);
        }

        return match ($field->type) {
            ImportFieldType::Text, ImportFieldType::Email, ImportFieldType::CountryCode => ParsedValue::of($cleaned),
            ImportFieldType::Integer => $this->integer($cleaned),
            ImportFieldType::Decimal => $numericCell ? $this->numericDecimal($cleaned) : $this->decimal($cleaned),
            ImportFieldType::Boolean => $this->boolean($cleaned),
            ImportFieldType::Date => $numericCell ? $this->serialDate($cleaned, $date1904) : $this->date($cleaned),
            ImportFieldType::Enum => $this->enum($field, $cleaned),
        };
    }

    private function numericDecimal(string $value): ParsedValue
    {
        return preg_match('/^[+-]?\d+(\.\d+)?$/', $value) === 1 ? ParsedValue::of($value) : ParsedValue::invalid();
    }

    private function serialDate(string $value, bool $date1904): ParsedValue
    {
        if (preg_match('/^\d+(\.\d+)?$/', $value) !== 1) {
            return ParsedValue::invalid();
        }

        $days = (int) floor((float) $value);
        $minimum = $date1904 ? 0 : 61;

        if ($days < $minimum || $days > 2958465) {
            return ParsedValue::invalid();
        }

        $base = new \DateTimeImmutable($date1904 ? '1904-01-01' : '1899-12-30');

        return ParsedValue::of($base->modify('+'.$days.' days')->format('Y-m-d'));
    }

    private function integer(string $value): ParsedValue
    {
        $digits = preg_replace('/[\s\x{00A0}]/u', '', $value);

        return is_string($digits) && preg_match('/^[+-]?\d+$/', $digits) === 1 ? ParsedValue::of((int) $digits) : ParsedValue::invalid();
    }

    private function decimal(string $value): ParsedValue
    {
        $stripped = preg_replace('/[\s\x{00A0}]|Ft$|HUF$|EUR$|€$/iu', '', $value);

        if (! is_string($stripped) || preg_match('/^[+-]?[\d.,]+$/', $stripped) !== 1) {
            return ParsedValue::invalid();
        }

        $lastComma = strrpos($stripped, ',');
        $lastDot = strrpos($stripped, '.');

        if ($lastComma !== false && $lastDot !== false) {
            $decimalSeparator = $lastComma > $lastDot ? ',' : '.';
        } elseif ($lastComma !== false) {
            $decimalSeparator = substr_count($stripped, ',') === 1 && strlen($stripped) - $lastComma - 1 !== 3 ? ',' : null;
        } elseif ($lastDot !== false) {
            $decimalSeparator = substr_count($stripped, '.') === 1 && strlen($stripped) - $lastDot - 1 !== 3 ? '.' : null;
        } else {
            $decimalSeparator = null;
        }

        $normalized = $decimalSeparator === null
            ? str_replace([',', '.'], '', $stripped)
            : str_replace($decimalSeparator, '.', str_replace($decimalSeparator === ',' ? '.' : ',', '', $stripped));

        return preg_match('/^[+-]?\d+(\.\d+)?$/', $normalized) === 1 ? ParsedValue::of($normalized) : ParsedValue::invalid();
    }

    private function boolean(string $value): ParsedValue
    {
        $normalized = HeaderNormalizer::normalize($value);

        return match (true) {
            in_array($normalized, self::TRUE_VALUES, true) => ParsedValue::of(true),
            in_array($normalized, self::FALSE_VALUES, true) => ParsedValue::of(false),
            default => ParsedValue::invalid(),
        };
    }

    private function date(string $value): ParsedValue
    {
        $candidate = preg_replace('/\s+/', '', rtrim($value, '.'));

        foreach (['!Y-m-d', '!Y.m.d', '!d.m.Y', '!d/m/Y', '!Y/m/d'] as $format) {
            $date = \DateTimeImmutable::createFromFormat($format, is_string($candidate) ? $candidate : $value);
            $errors = \DateTimeImmutable::getLastErrors();

            if ($date !== false && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))) {
                return ParsedValue::of($date->format('Y-m-d'));
            }
        }

        return ParsedValue::invalid();
    }

    private function enum(ImportField $field, string $value): ParsedValue
    {
        $normalized = HeaderNormalizer::normalize($value);

        foreach ($field->enumValues as $candidate) {
            if (HeaderNormalizer::normalize($candidate) === $normalized) {
                return ParsedValue::of($candidate);
            }
        }

        foreach ($field->enumAliases as $alias => $candidate) {
            if (HeaderNormalizer::normalize($alias) === $normalized) {
                return ParsedValue::of($candidate);
            }
        }

        return ParsedValue::invalid();
    }
}
