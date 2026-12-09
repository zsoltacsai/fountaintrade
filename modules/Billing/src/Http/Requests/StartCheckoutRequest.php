<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Http\Requests;

use FountainTrade\Billing\Contracts\BillingCycle;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StartCheckoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'plan' => ['required', 'string', 'max:64'],
            'addons' => ['nullable', 'array', 'max:10'],
            'addons.*' => ['string', 'max:64'],
            'cycle' => ['required', Rule::enum(BillingCycle::class)],
        ];
    }

    /**
     * @return list<string>
     */
    public function addons(): array
    {
        $addons = $this->validated('addons');

        return is_array($addons) ? array_values(array_map(strval(...), $addons)) : [];
    }

    public function cycle(): BillingCycle
    {
        return BillingCycle::from((string) $this->validated('cycle'));
    }
}
