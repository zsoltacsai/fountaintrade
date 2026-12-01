<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class StoreReceiptRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $lines = $this->input('lines');

        if (is_array($lines)) {
            $lines = array_map(static fn (mixed $line): mixed => is_array($line) ? [
                'product_sku' => is_string($line['product_sku'] ?? null) ? trim($line['product_sku']) : null,
                'quantity' => is_string($line['quantity'] ?? null) ? trim($line['quantity']) : ($line['quantity'] ?? null),
                'unit_cost' => is_string($line['unit_cost'] ?? null) ? trim($line['unit_cost']) : ($line['unit_cost'] ?? null),
                'vat_rate_bp' => $line['vat_rate_bp'] ?? null,
            ] : $line, $lines);
        }

        $this->merge([
            'lines' => $lines,
            'note' => is_string($this->input('note')) && trim((string) $this->input('note')) !== '' ? trim((string) $this->input('note')) : null,
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'supplier_id' => ['nullable', 'integer', 'min:1'],
            'location_id' => ['required', 'integer', 'min:1'],
            'note' => ['nullable', 'string', 'max:500'],
            'lines' => ['required', 'array', 'min:1', 'max:50'],
            'lines.*.product_sku' => ['required', 'string', 'max:64'],
            'lines.*.quantity' => ['required', 'string', 'max:16', 'regex:/^(?!0+(?:[.,]0+)?$)\d{1,9}([.,]\d{1,3})?$/'],
            'lines.*.unit_cost' => ['required', 'string', 'max:16', 'regex:/^\d{1,9}([.,]\d{1,2})?$/'],
            'lines.*.vat_rate_bp' => ['required', 'integer', 'between:0,10000'],
        ];
    }
}
