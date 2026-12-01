<?php

declare(strict_types=1);

namespace FountainTrade\Cash\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class OpenSessionRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'register_id' => ['required', 'integer', 'min:1'],
            'opening_float' => ['required', 'string', 'max:16', 'regex:/^\d{1,9}([.,]\d{1,2})?$/'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'opening_float' => is_string($this->input('opening_float')) ? trim((string) $this->input('opening_float')) : $this->input('opening_float'),
        ]);
    }
}
