<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Onboarding;

use App\Models\User;
use FountainTrade\Core\Contracts\Onboarding\OnboardingStep;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Inventory\Models\Location;
use FountainTrade\Inventory\Services\LocationCreator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final readonly class FirstLocationStep implements OnboardingStep
{
    public const string KEY = 'location';

    public function __construct(private LocationCreator $locations, private TenantContext $tenantContext) {}

    public function key(): string
    {
        return self::KEY;
    }

    public function order(): int
    {
        return 50;
    }

    public function title(): string
    {
        return __('inventory::onboarding.location.title');
    }

    public function description(): string
    {
        return __('inventory::onboarding.location.description');
    }

    public function permission(): string
    {
        return 'inventory.locations.manage';
    }

    public function module(): string
    {
        return 'inventory';
    }

    public function feature(): ?string
    {
        return null;
    }

    public function settingsRoute(): string
    {
        return 'inventory.locations.index';
    }

    public function isRelevant(): bool
    {
        return ! Location::query()->exists();
    }

    public function current(): array
    {
        return [
            'code' => 'MAIN',
            'name' => __('inventory::onboarding.location.default_name'),
        ];
    }

    public function options(): array
    {
        return [];
    }

    public function rules(): array
    {
        return [
            'code' => [
                'required',
                'string',
                'max:32',
                Rule::unique('inventory_locations', 'code')->where('tenant_id', $this->tenantContext->currentTenantId()),
            ],
            'name' => ['required', 'string', 'max:120'],
            'address_line1' => ['nullable', 'string', 'max:255'],
            'postal_code' => ['nullable', 'string', 'max:32'],
            'city' => ['nullable', 'string', 'max:120'],
        ];
    }

    public function apply(User $actor, array $input): void
    {
        if (Location::query()->exists()) {
            throw ValidationException::withMessages(['code' => __('inventory::onboarding.location.already_exists')]);
        }

        $this->locations->create([
            'code' => (string) $input['code'],
            'name' => (string) $input['name'],
            'address_line1' => $this->optional($input, 'address_line1'),
            'postal_code' => $this->optional($input, 'postal_code'),
            'city' => $this->optional($input, 'city'),
        ], $actor->id);
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function optional(array $input, string $key): ?string
    {
        $value = $input[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }
}
