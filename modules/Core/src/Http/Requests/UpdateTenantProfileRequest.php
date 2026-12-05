<?php

declare(strict_types=1);

namespace FountainTrade\Core\Http\Requests;

use Closure;
use FountainTrade\Core\Contracts\Tenancy\PaymentMethod;
use FountainTrade\Core\Contracts\Tenancy\TenantTimezone;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateTenantProfileRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'short_name' => ['nullable', 'string', 'max:120'],
            'contact_name' => ['required', 'string', 'max:255'],
            'contact_email' => ['required', 'string', 'email', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'max:32'],
            'invoice_notification_email' => ['required', 'string', 'email', 'max:255'],
            'default_payment_method' => ['required', 'string', Rule::enum(PaymentMethod::class)],
            'default_payment_terms_days' => ['required', 'integer', 'min:0', 'max:365'],
            'timezone' => [
                'required',
                'string',
                'max:64',
                static function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_string($value) || ! app(TenantTimezone::class)->isValid($value)) {
                        $fail('validation.timezone')->translate();
                    }
                },
            ],
        ];
    }

    protected function prepareForValidation(): void
    {
        foreach (['short_name', 'contact_phone'] as $field) {
            $value = $this->input($field);

            if (is_string($value) && trim($value) === '') {
                $this->merge([$field => null]);
            }
        }
    }
}
