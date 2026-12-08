<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Http\Requests;

final class SaleLinePayload
{
    public static function normalize(mixed $lines): mixed
    {
        if (! is_array($lines)) {
            return $lines;
        }

        return array_map(static function (mixed $line): mixed {
            if (! is_array($line)) {
                return $line;
            }

            return [
                'product_sku' => is_string($line['product_sku'] ?? null) ? trim($line['product_sku']) : null,
                'description' => is_string($line['description'] ?? null) ? trim($line['description']) : null,
                'quantity' => is_string($line['quantity'] ?? null) ? trim($line['quantity']) : ($line['quantity'] ?? null),
                'unit_price' => is_string($line['unit_price'] ?? null) ? trim($line['unit_price']) : ($line['unit_price'] ?? null),
                'vat_rate_code' => is_string($line['vat_rate_code'] ?? null) ? strtolower(trim($line['vat_rate_code'])) : null,
                'price_basis' => is_string($line['price_basis'] ?? null) ? strtolower(trim($line['price_basis'])) : 'net',
            ];
        }, $lines);
    }

    /**
     * @return array<string, list<string>>
     */
    public static function rules(): array
    {
        return [
            'lines' => ['required', 'array', 'min:1', 'max:50'],
            'lines.*.product_sku' => ['nullable', 'string', 'max:64'],
            'lines.*.description' => ['nullable', 'string', 'max:255'],
            'lines.*.quantity' => ['required', 'string', 'max:16', 'regex:/^\d{1,9}([.,]\d{1,3})?$/'],
            'lines.*.unit_price' => ['required', 'string', 'max:16', 'regex:/^\d{1,9}([.,]\d{1,2})?$/'],
            'lines.*.vat_rate_code' => ['required', 'string', 'max:32', 'regex:/^[a-z0-9_]+$/'],
            'lines.*.price_basis' => ['nullable', 'string', 'in:net,gross'],
        ];
    }
}
