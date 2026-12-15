<?php

declare(strict_types=1);

namespace FountainTrade\Cash\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class CloseSessionRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'session_id' => ['required', 'integer', 'min:1'],
            'counted_cash' => ['required', 'string', 'max:16', 'regex:/^\d{1,9}([.,]\d{1,2})?$/'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'counted_cash' => is_string($this->input('counted_cash')) ? trim((string) $this->input('counted_cash')) : $this->input('counted_cash'),
            'note' => is_string($this->input('note')) ? trim((string) $this->input('note')) : $this->input('note'),
        ]);
    }
}
