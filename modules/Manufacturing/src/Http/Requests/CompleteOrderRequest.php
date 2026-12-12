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
        ];
    }
}
