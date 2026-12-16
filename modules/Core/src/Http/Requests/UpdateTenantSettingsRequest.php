<?php

declare(strict_types=1);

namespace FountainTrade\Core\Http\Requests;

use Closure;
use FountainTrade\Core\Contracts\Countries\CountryRepository;
use FountainTrade\Core\Contracts\I18n\LocaleRegistry;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateTenantSettingsRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'locale' => ['nullable', 'string', Rule::in(app(LocaleRegistry::class)->supportedCodes())],
            'default_country' => [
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
