<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Http\Requests;

use FountainTrade\Pos\Contracts\PaymentMethod;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreSaleRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $lines = $this->input('lines');

        if (is_array($lines)) {
            $lines = array_map(static function (mixed $line): mixed {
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

        $this->merge([
            'lines' => $lines,
            'cash_received' => is_string($this->input('cash_received')) ? trim((string) $this->input('cash_received')) : $this->input('cash_received'),
            'note' => is_string($this->input('note')) && trim((string) $this->input('note')) !== '' ? trim((string) $this->input('note')) : null,
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'location_id' => ['required', 'integer', 'min:1'],
            'customer_id' => ['nullable', 'integer', 'min:1'],
            'payment_method' => ['required', Rule::enum(PaymentMethod::class)],
            'cash_received' => [
                'nullable',
                'required_if:payment_method,'.PaymentMethod::Cash->value,
                'string',
                'max:16',
                'regex:/^\d{1,9}([.,]\d{1,2})?$/',
            ],
            'note' => ['nullable', 'string', 'max:500'],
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
