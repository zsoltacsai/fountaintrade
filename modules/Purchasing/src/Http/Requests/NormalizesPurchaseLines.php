<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;

trait NormalizesPurchaseLines
{
    protected function normalizedLines(): mixed
    {
        $lines = $this->input('lines');

        if (! is_array($lines)) {
            return $lines;
        }

        return array_map(static fn (mixed $line): mixed => is_array($line) ? [
            'product_sku' => is_string($line['product_sku'] ?? null) ? trim($line['product_sku']) : null,
            'quantity' => is_string($line['quantity'] ?? null) ? trim($line['quantity']) : ($line['quantity'] ?? null),
            'unit_cost' => is_string($line['unit_cost'] ?? null) ? trim($line['unit_cost']) : ($line['unit_cost'] ?? null),
            'vat_rate_bp' => $line['vat_rate_bp'] ?? null,
        ] : $line, $lines);
    }

    protected function normalizedNote(): ?string
    {
        $note = $this->input('note');

        return is_string($note) && trim($note) !== '' ? trim($note) : null;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    protected function lineRules(): array
    {
        return [
            'lines' => ['required', 'array', 'min:1', 'max:50'],
            'lines.*.product_sku' => ['required', 'string', 'max:64'],
            'lines.*.quantity' => ['required', 'string', 'max:16', 'regex:/^(?!0+(?:[.,]0+)?$)\d{1,9}([.,]\d{1,3})?$/'],
            'lines.*.unit_cost' => ['required', 'string', 'max:16', 'regex:/^\d{1,9}([.,]\d{1,2})?$/'],
            'lines.*.vat_rate_bp' => ['required', 'integer', 'between:0,10000'],
        ];
    }
}
