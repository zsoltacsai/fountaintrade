<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Http\Requests;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Entitlements\PlanData;
use FountainTrade\Core\Contracts\Entitlements\PlanRepository;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class IssueCouponRequest extends FormRequest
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
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'plan' => ['required', 'string', Rule::in($slugs)],
            'months' => ['nullable', 'integer', 'min:1', 'max:120'],
            'expires_at' => ['nullable', 'date', 'after:now'],
            'issued_to' => ['nullable', 'string', 'max:120'],
            'countries' => ['nullable', 'array', 'max:50'],
            'countries.*' => ['string', 'size:2', 'alpha'],
            'count' => ['required', 'integer', 'min:1', 'max:200'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ];
    }

    public function expiresAt(): ?CarbonImmutable
    {
        $value = $this->validated('expires_at');

        return is_string($value) && $value !== '' ? CarbonImmutable::parse($value) : null;
    }

    public function months(): ?int
    {
        $value = $this->validated('months');

        return is_numeric($value) ? (int) $value : null;
    }

    /**
     * @return list<string>|null
     */
    public function countries(): ?array
    {
        $value = $this->validated('countries');

        return is_array($value) && $value !== [] ? array_values(array_map(static fn (mixed $country): string => strtoupper((string) $country), $value)) : null;
    }
}
