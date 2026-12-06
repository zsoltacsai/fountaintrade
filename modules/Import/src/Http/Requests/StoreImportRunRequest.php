<?php

declare(strict_types=1);

namespace FountainTrade\Import\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class StoreImportRunRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'target' => ['required', 'string', 'max:32'],
            'file' => ['required', 'file'],
            'profile' => ['nullable', 'string', 'max:64'],
        ];
    }
}
