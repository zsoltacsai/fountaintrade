<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class SetStockThresholdRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $sku = $this->input('product_sku');
        $minimum = $this->input('min_quantity');

        if (is_string($minimum)) {
            $minimum = trim($minimum);
            $minimum = $minimum === '' ? null : (preg_match('/^\d{1,9},\d{1,3}$/', $minimum) === 1 ? str_replace(',', '.', $minimum) : $minimum);
        }

        $this->merge([
            'product_sku' => is_string($sku) ? trim($sku) : $sku,
            'min_quantity' => $minimum,
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'product_sku' => ['required', 'string', 'max:64'],
            'min_quantity' => ['present', 'nullable', 'string', 'regex:/^\d{1,9}(?:\.\d{1,3})?$/'],
        ];
    }
}
