<?php

declare(strict_types=1);

namespace FountainTrade\Import\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class SaveImportTemplateRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'run_id' => ['required', 'integer', 'min:1'],
            'name' => ['required', 'string', 'min:1', 'max:80', 'regex:/^[^\x00-\x1F\x7F]+$/u'],
        ];
    }
}
