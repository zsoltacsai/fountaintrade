<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Sales;

use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;

final class SaleRequestFingerprint
{
    /**
     * @param  array{location_id: int|string, customer_id?: int|string|null, payment_method: string, cash_received?: string|null, note?: string|null, lines: list<array{product_sku?: string|null, description?: string|null, quantity: string, unit_price: string, vat_rate_code: string, price_basis?: string|null}>}  $sale
     */
    public static function of(int|string $userId, array $sale): string
    {
        $lines = array_map(static fn (array $line): array => [
            'sku' => strtolower(trim((string) ($line['product_sku'] ?? ''))),
            'description' => trim((string) ($line['description'] ?? '')),
            'quantity' => self::decimal((string) $line['quantity']),
            'unit_price' => self::decimal((string) $line['unit_price']),
            'vat_rate_code' => strtolower(trim($line['vat_rate_code'])),
            'price_basis' => ($line['price_basis'] ?? 'net') === 'gross' ? 'gross' : 'net',
        ], $sale['lines']);

        return hash('sha256', json_encode([
            'user' => (string) $userId,
            'location_id' => (int) $sale['location_id'],
            'customer_id' => isset($sale['customer_id']) ? (int) $sale['customer_id'] : null,
            'payment_method' => $sale['payment_method'],
            'cash_received' => self::decimal((string) ($sale['cash_received'] ?? '')),
            'note' => trim((string) ($sale['note'] ?? '')),
            'lines' => $lines,
        ], JSON_THROW_ON_ERROR));
    }

    public static function decimal(string $value): string
    {
        $value = str_replace(',', '.', trim($value));

        if ($value === '') {
            return '';
        }

        try {
            $number = BigDecimal::of($value);
        } catch (MathException) {
            return $value;
        }

        if ($number->isZero()) {
            return '0';
        }

        $plain = $number->toScale(max($number->getScale(), 0))->__toString();

        return str_contains($plain, '.') ? rtrim(rtrim($plain, '0'), '.') : $plain;
    }
}
