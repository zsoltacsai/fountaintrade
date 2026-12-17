<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Documents;

final class OwnDocumentDiff
{
    private const array HEADER_PATHS = [
        'buyer.name',
        'buyer.tax_number',
        'buyer.eu_vat_number',
        'buyer.taxpayer_status',
        'buyer.country',
        'buyer.postal_code',
        'buyer.city',
        'buyer.state',
        'buyer.address_line',
        'buyer.street',
        'buyer.house_number',
        'payment_method',
        'dates.fulfillment',
        'dates.due',
        'language',
        'note',
        'cash_accounting',
    ];

    private const string NUMBER = '/^[+-]?\d+(\.\d+)?$/';

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return array{header: array<string, array{before: mixed, after: mixed}>, lines: list<array{index: int, change: string, before: array<string, mixed>|null, after: array<string, mixed>|null}>, totals: array{net: int, tax: int, gross: int}}
     */
    public static function between(array $before, array $after): array
    {
        $header = [];

        foreach (self::HEADER_PATHS as $path) {
            $old = self::at($before, $path);
            $new = self::at($after, $path);

            if ($old !== $new) {
                $header[$path] = ['before' => $old, 'after' => $new];
            }
        }

        $oldLines = self::lines($before);
        $newLines = self::lines($after);
        $lines = [];

        for ($position = 0, $count = max(count($oldLines), count($newLines)); $position < $count; $position++) {
            $old = $oldLines[$position] ?? null;
            $new = $newLines[$position] ?? null;

            $change = match (true) {
                $old === null => 'added',
                $new === null => 'removed',
                ! self::sameLine($old, $new, 1) => 'modified',
                default => null,
            };

            if ($change !== null) {
                $lines[] = ['index' => $position + 1, 'change' => $change, 'before' => $old, 'after' => $new];
            }
        }

        return [
            'header' => $header,
            'lines' => $lines,
            'totals' => [
                'net' => self::total($after, 'net') - self::total($before, 'net'),
                'tax' => self::total($after, 'tax') - self::total($before, 'tax'),
                'gross' => self::total($after, 'gross') - self::total($before, 'gross'),
            ],
        ];
    }

    /**
     * @param  array{header: array<string, mixed>, lines: list<mixed>, totals: array<string, int>}  $diff
     */
    public static function isEmpty(array $diff): bool
    {
        return $diff['header'] === [] && $diff['lines'] === [];
    }

    /**
     * @param  array<string, mixed>  $original
     * @param  array<string, mixed>  $storno
     */
    public static function negates(array $original, array $storno): bool
    {
        $oldLines = self::lines($original);
        $newLines = self::lines($storno);

        if ($oldLines === [] || count($oldLines) !== count($newLines)) {
            return false;
        }

        foreach ($oldLines as $position => $line) {
            if (! self::sameLine($line, $newLines[$position], -1)) {
                return false;
            }
        }

        foreach (['net', 'tax', 'gross'] as $key) {
            if (self::total($storno, $key) !== -self::total($original, $key)) {
                return false;
            }
        }

        return self::summariesNegate(self::summary($original), self::summary($storno));
    }

    public static function sameQuantity(mixed $first, mixed $second): bool
    {
        $first = is_int($first) ? (string) $first : $first;
        $second = is_int($second) ? (string) $second : $second;

        if (is_string($first) && is_string($second) && is_numeric($first) && is_numeric($second) && preg_match(self::NUMBER, $first) === 1 && preg_match(self::NUMBER, $second) === 1) {
            return bccomp($first, $second, 9) === 0;
        }

        return $first === $second;
    }

    /**
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     */
    private static function sameLine(array $old, array $new, int $sign): bool
    {
        foreach (['description', 'unit', 'vat_rate_code', 'vat_treatment'] as $key) {
            if (($old[$key] ?? null) !== ($new[$key] ?? null)) {
                return false;
            }
        }

        foreach (['unit_price_net', 'vat_rate_bp'] as $key) {
            if (! is_int($old[$key] ?? null) || ($old[$key] ?? null) !== ($new[$key] ?? null)) {
                return false;
            }
        }

        foreach (['net', 'tax', 'gross'] as $key) {
            if (! is_int($old[$key] ?? null) || ! is_int($new[$key] ?? null) || $sign * $old[$key] !== $new[$key]) {
                return false;
            }
        }

        return self::sameQuantity($old['quantity'] ?? null, $new['quantity'] ?? null);
    }

    /**
     * @param  list<array<string, mixed>>  $original
     * @param  list<array<string, mixed>>  $storno
     */
    private static function summariesNegate(array $original, array $storno): bool
    {
        if (count($original) !== count($storno)) {
            return false;
        }

        foreach ($original as $position => $row) {
            $other = $storno[$position];

            if (($row['vat_rate_bp'] ?? null) !== ($other['vat_rate_bp'] ?? null) || ($row['vat_rate_code'] ?? null) !== ($other['vat_rate_code'] ?? null)) {
                return false;
            }

            foreach (['net', 'tax', 'gross'] as $key) {
                if (! is_int($row[$key] ?? null) || ! is_int($other[$key] ?? null) || $other[$key] !== -$row[$key]) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $body
     * @return list<array<string, mixed>>
     */
    private static function lines(array $body): array
    {
        return self::rows($body['lines'] ?? []);
    }

    /**
     * @param  array<string, mixed>  $body
     * @return list<array<string, mixed>>
     */
    private static function summary(array $body): array
    {
        return self::rows($body['vat_summary'] ?? []);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function rows(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, is_array(...))) : [];
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private static function total(array $body, string $key): int
    {
        $value = is_array($body['totals'] ?? null) ? ($body['totals'][$key] ?? null) : null;

        return is_int($value) ? $value : 0;
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private static function at(array $body, string $path): mixed
    {
        $value = $body;

        foreach (explode('.', $path) as $segment) {
            if (! is_array($value)) {
                return null;
            }

            $value = $value[$segment] ?? null;
        }

        return $value;
    }
}
