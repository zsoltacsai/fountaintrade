<?php

declare(strict_types=1);

namespace FountainTrade\Cash\Http\Requests;

use FountainTrade\Cash\Contracts\CashLimits;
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
            'type' => ['required', Rule::in(array_column(CashMovementType::cases(), 'value'))],
            'amount' => ['required', 'string', 'max:16', 'regex:/^\d{1,9}([.,]\d{1,2})?$/'],
            'reference' => ['nullable', 'required_if:type,'.CashMovementType::Sale->value, 'string', 'regex:/^#\d{1,18}$/'],
            'operation_key' => ['nullable', 'string', 'max:'.CashLimits::MAX_OPERATION_KEY_LENGTH, 'regex:/^[A-Za-z0-9-]{8,64}$/'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $reference = is_string($this->input('reference')) ? trim((string) $this->input('reference')) : null;

        if ($this->input('type') !== CashMovementType::Sale->value || $reference === '') {
            $reference = null;
        } elseif ($reference !== null && ctype_digit($reference)) {
            $reference = '#'.$reference;
        }

        $this->merge([
            'amount' => is_string($this->input('amount')) ? trim((string) $this->input('amount')) : $this->input('amount'),
            'reference' => $reference,
            'note' => is_string($this->input('note')) && trim((string) $this->input('note')) !== '' ? trim((string) $this->input('note')) : null,
        ]);
    }
}
