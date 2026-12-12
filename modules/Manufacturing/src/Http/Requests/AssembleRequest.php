<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class AssembleRequest extends FormRequest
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
            'product_sku' => ['required', 'string', 'max:64'],
            'location_id' => ['required', 'integer', 'min:1'],
            'planned_quantity' => ['required', 'string', 'max:20'],
            'operation_key' => ['required', 'string', 'max:64'],
            'lot_number' => ['nullable', 'string', 'max:64'],
            'expires_on' => ['nullable', 'date_format:Y-m-d'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }
}
