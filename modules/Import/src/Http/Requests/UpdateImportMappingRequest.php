<?php

declare(strict_types=1);

namespace FountainTrade\Import\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class UpdateImportMappingRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'mapping' => ['present', 'array'],
            'mapping.*' => ['nullable'],
            'options' => ['nullable', 'array'],
            'options.*' => ['nullable', 'string', 'max:32'],
            'encoding' => ['nullable', 'string', 'max:24'],
            'delimiter' => ['nullable', 'string', 'in:semicolon,comma,tab'],
            'header_row' => ['nullable', 'integer', 'between:1,20'],
            'sheet' => ['nullable', 'string', 'max:255'],
            'profile' => ['nullable', 'string', 'max:64'],
        ];
    }
}
