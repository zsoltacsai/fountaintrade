<?php

declare(strict_types=1);

namespace App\Http\Requests;

use FountainTrade\Core\Contracts\I18n\LocaleRegistry;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateLocaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(LocaleRegistry $locales): array
    {
        return [
            'locale' => ['required', 'string', Rule::in($locales->supportedCodes())],
        ];
    }
}
