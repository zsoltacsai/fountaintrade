<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Http\Requests;

use FountainTrade\Pos\Contracts\PaymentMethod;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class QuoteSaleRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $cash = $this->input('cash_received');

        $this->merge([
            'lines' => SaleLinePayload::normalize($this->input('lines', [])),
            'cash_received' => is_string($cash) && trim($cash) !== '' ? trim($cash) : null,
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...SaleLinePayload::rules(),
            'lines' => ['present', 'array', 'max:50'],
            'payment_method' => ['required', Rule::enum(PaymentMethod::class)],
            'cash_received' => ['nullable', 'string', 'max:16', 'regex:/^\d{1,9}([.,]\d{1,2})?$/'],
        ];
    }
}
