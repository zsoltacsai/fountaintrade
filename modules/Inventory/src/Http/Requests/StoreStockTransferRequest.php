<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class StoreStockTransferRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $lines = $this->input('lines');
        $note = $this->input('note');

        $this->merge([
            'lines' => is_array($lines) ? array_values(array_map(static function (mixed $line): mixed {
                if (! is_array($line)) {
                    return $line;
                }

                $sku = $line['product_sku'] ?? null;
                $quantity = $line['quantity'] ?? null;

                if (is_string($quantity)) {
                    $quantity = trim($quantity);
                    $quantity = preg_match('/^\d{1,9},\d{1,3}$/', $quantity) === 1 ? str_replace(',', '.', $quantity) : $quantity;
                }

                return ['product_sku' => is_string($sku) ? trim($sku) : $sku, 'quantity' => $quantity];
            }, $lines)) : $lines,
            'note' => is_string($note) && trim($note) !== '' ? trim($note) : null,
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'from_location_id' => ['required', 'integer'],
            'to_location_id' => ['required', 'integer', 'different:from_location_id'],
            'operation_key' => ['nullable', 'string', 'max:64'],
            'note' => ['nullable', 'string', 'max:500'],
            'lines' => ['required', 'array', 'min:1', 'max:200'],
            'lines.*.product_sku' => ['required', 'string', 'max:64'],
            'lines.*.quantity' => ['required', 'string', 'regex:/^\d{1,9}(?:\.\d{1,3})?$/'],
        ];
    }
}
