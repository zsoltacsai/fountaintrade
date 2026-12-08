<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class SubmitCountsRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $counts = $this->input('counts');

        if (! is_array($counts)) {
            return;
        }

        $this->merge(['counts' => array_map(static function (mixed $count): mixed {
            if (! is_array($count)) {
                return $count;
            }

            return [
                'product_id' => $count['product_id'] ?? null,
                'quantity' => is_string($count['quantity'] ?? null) ? str_replace(',', '.', trim($count['quantity'])) : ($count['quantity'] ?? null),
            ];
        }, $counts)]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'stock_take_id' => ['required', 'integer', 'min:1'],
            'counts' => ['required', 'array', 'min:1', 'max:500'],
            'counts.*.product_id' => ['required', 'integer', 'min:1'],
            'counts.*.quantity' => ['required', 'string', 'regex:/^\d{1,9}(\.\d{1,3})?$/'],
        ];
    }
}
