<?php

declare(strict_types=1);

namespace FountainTrade\Core\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class TaxpayerLookupRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $taxNumber = $this->input('tax_number');

        if (is_string($taxNumber)) {
            $this->merge(['tax_number' => trim($taxNumber)]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'tax_number' => ['required', 'string', 'max:32', 'regex:/^\d{8}(?:-\d-\d{2})?$/'],
        ];
    }
}
