<?php

declare(strict_types=1);

namespace FountainTrade\Core\Http\Requests;

use Closure;
use FountainTrade\Core\Contracts\Countries\CountryRepository;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class UpdateDefaultCountryRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'default_country' => [
                'present',
                'nullable',
                'string',
                'size:2',
                static function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_string($value) || app(CountryRepository::class)->find($value) === null) {
                        $fail('validation.exists')->translate();
                    }
                },
            ],
        ];
    }

    protected function prepareForValidation(): void
    {
        $value = $this->input('default_country');

        if (is_string($value)) {
            $trimmed = strtoupper(trim($value));

            $this->merge(['default_country' => $trimmed === '' ? null : $trimmed]);
        }
    }
}
