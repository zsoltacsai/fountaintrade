<?php

declare(strict_types=1);

namespace FountainTrade\Core\Http\Requests;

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
        ];
    }
}
