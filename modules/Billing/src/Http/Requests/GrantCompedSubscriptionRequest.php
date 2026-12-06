<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Http\Requests;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Entitlements\PlanData;
use FountainTrade\Core\Contracts\Entitlements\PlanRepository;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class GrantCompedSubscriptionRequest extends FormRequest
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
        $slugs = array_map(
            static fn (PlanData $plan): string => $plan->slug,
            $this->container->make(PlanRepository::class)->all(),
        );

        return [
            'plan' => ['required', 'string', Rule::in($slugs)],
            'comped_until' => ['nullable', 'date', 'after:now'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ];
    }

    public function compedUntil(): ?CarbonImmutable
    {
        $value = $this->validated('comped_until');

        return is_string($value) && $value !== '' ? CarbonImmutable::parse($value) : null;
    }
}
