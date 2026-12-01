<?php

declare(strict_types=1);

namespace FountainTrade\Cash\Http\Requests;

use FountainTrade\Cash\Contracts\CashMovementType;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreCashMovementRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'session_id' => ['required', 'integer', 'min:1'],
            'type' => ['required', Rule::in([CashMovementType::In->value, CashMovementType::Out->value])],
            'amount' => ['required', 'string', 'max:16', 'regex:/^\d{1,9}([.,]\d{1,2})?$/'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'amount' => is_string($this->input('amount')) ? trim((string) $this->input('amount')) : $this->input('amount'),
            'note' => is_string($this->input('note')) && trim((string) $this->input('note')) !== '' ? trim((string) $this->input('note')) : null,
        ]);
    }
}
