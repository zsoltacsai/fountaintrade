<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use FountainTrade\Invoicing\Contracts\PrivateApi\PrivateApiMode;
use FountainTrade\Invoicing\Contracts\PrivateApi\PrivateApiScope;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreIntegrationGrantRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'user_id' => ['required', 'integer', 'min:1'],
            'tenant_id' => ['required', 'integer', 'min:1'],
            'mode' => ['sometimes', 'string', Rule::in(PrivateApiMode::values())],
            'confirm_live' => ['nullable', 'boolean', 'accepted_if:mode,live'],
            'scopes' => ['required', 'array', 'min:1'],
            'scopes.*' => ['string', Rule::in(PrivateApiScope::values())],
            'expires_in_days' => ['required', 'integer', 'min:1', 'max:'.(int) config('invoicing.private_api.max_grant_days', 365)],
            'daily_issue_limit' => ['required', 'integer', 'min:1', 'max:10000'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
            'password' => ['required', 'string', 'current_password'],
        ];
    }
}
