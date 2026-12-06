<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use FountainTrade\Invoicing\Contracts\PrivateApi\PrivateApiScope;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreIntegrationTokenRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:1', 'max:80'],
            'client_key' => ['required', 'string', 'max:40'],
            'scopes' => ['required', 'array', 'min:1'],
            'scopes.*' => ['string', Rule::in(PrivateApiScope::values())],
            'ip_allowlist' => ['nullable', 'string', 'max:1000'],
            'expires_in_days' => ['required', 'integer', 'min:1', 'max:'.(int) config('invoicing.private_api.max_token_days', 365)],
            'password' => ['required', 'string', 'current_password'],
        ];
    }
}
