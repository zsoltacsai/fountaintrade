<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class SendReceiptEmailRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['email' => is_string($this->input('email')) ? trim((string) $this->input('email')) : $this->input('email')]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email:rfc', 'max:190'],
        ];
    }
}
