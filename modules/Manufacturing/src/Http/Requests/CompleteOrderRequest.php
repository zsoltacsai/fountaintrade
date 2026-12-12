<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class CompleteOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'operation_key' => ['required', 'string', 'max:64'],
            'good_quantity' => ['nullable', 'string', 'max:20'],
            'scrap_quantity' => ['nullable', 'string', 'max:20'],
            'lot_number' => ['nullable', 'string', 'max:64'],
            'expires_on' => ['nullable', 'date_format:Y-m-d'],
            'substitutions' => ['nullable', 'array', 'max:100'],
            'substitutions.*.component_sku' => ['required', 'string', 'max:64'],
            'substitutions.*.substitute_sku' => ['required', 'string', 'max:64'],
            'by_products' => ['nullable', 'array', 'max:50'],
            'by_products.*.sku' => ['required', 'string', 'max:64'],
            'by_products.*.quantity' => ['required', 'string', 'max:20'],
        ];
    }
}
