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
        $this->merge([
            'lines' => SaleLinePayload::normalize($this->input('lines')),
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
            ...SaleLinePayload::rules(),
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
        ];
    }
}
