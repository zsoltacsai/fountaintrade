<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class SearchCustomersRequest extends FormRequest
{
    public const int MIN_TERM_LENGTH = 2;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'q' => ['required', 'string', 'min:'.self::MIN_TERM_LENGTH, 'max:100'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $term = $this->input('q');

        if (is_string($term)) {
            $this->merge(['q' => trim($term)]);
        }
    }
}
