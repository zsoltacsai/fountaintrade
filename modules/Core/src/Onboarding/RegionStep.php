<?php

declare(strict_types=1);

namespace FountainTrade\Core\Onboarding;

use App\Models\User;
use DateTimeZone;
use FountainTrade\Core\Contracts\Countries\CountryData;
use FountainTrade\Core\Contracts\Countries\CountryRepository;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Onboarding\OnboardingStep;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantDefaultCountry;
use FountainTrade\Core\Http\Requests\UpdateDefaultCountryRequest;
use FountainTrade\Core\Http\Requests\UpdateTenantProfileRequest;
use FountainTrade\Core\Models\Tenant;
use FountainTrade\Core\Tenancy\DefaultCountrySettings;
use FountainTrade\Core\Tenancy\TenantProfileService;
use Illuminate\Support\Arr;

final readonly class RegionStep implements OnboardingStep
{
    public const string KEY = 'region';

    public function __construct(
        private TenantProfileService $profiles,
        private DefaultCountrySettings $countrySettings,
        private TenantDefaultCountry $effectiveCountry,
        private CountryRepository $countries,
        private TenantContext $tenantContext,
        private FeatureFlags $features,
    ) {}

    public function key(): string
    {
        return self::KEY;
    }

    public function order(): int
    {
        return 20;
    }

    public function title(): string
    {
        return __('core::onboarding.steps.region.title');
    }

    public function description(): string
    {
        return __('core::onboarding.steps.region.description');
    }

    public function permission(): string
    {
        return OnboardingWizard::MANAGE_PERMISSION;
    }

    public function module(): ?string
    {
        return null;
    }

    public function feature(): ?string
    {
        return null;
    }

    public function settingsRoute(): string
    {
        return 'core.default-country.show';
    }

    public function isRelevant(): bool
    {
        return $this->profiles->current() !== null;
    }

    public function current(): array
    {
        $tenantId = $this->tenantContext->currentTenantId();
        $tenant = $tenantId === null ? null : Tenant::query()->find($tenantId);
        $configured = $tenant === null ? null : ($tenant->settings[TenantDefaultCountry::SETTING] ?? null);

        return [
            'company_country' => $tenant?->country_code,
            'currency' => $tenant?->currency_code,
            'default_country' => is_string($configured) ? $configured : null,
            'effective_default_country' => $tenant === null ? null : $this->effectiveCountry->forTenant($tenant->id),
            'timezone' => $this->profiles->current()?->timezone,
        ];
    }

    public function options(): array
    {
        $hungarian = app()->getLocale() === 'hu';

        return [
            'default_country_available' => $this->features->active(DefaultCountrySettings::FLAG),
            'countries' => array_map(
                static fn (CountryData $country): array => [
                    'value' => $country->code,
                    'label' => $hungarian ? $country->nameHu : $country->nameEn,
                ],
                $this->countries->all(),
            ),
            'timezones' => DateTimeZone::listIdentifiers(DateTimeZone::ALL),
        ];
    }

    public function rules(): array
    {
        $rules = [
            'timezone' => ['sometimes', ...(array) (new UpdateTenantProfileRequest)->rules()['timezone']],
        ];

        if ($this->features->active(DefaultCountrySettings::FLAG)) {
            $rules['default_country'] = [
                'sometimes',
                ...array_values(array_filter(
                    (array) (new UpdateDefaultCountryRequest)->rules()['default_country'],
                    static fn (mixed $rule): bool => $rule !== 'present',
                )),
            ];
        }

        return $rules;
    }

    public function apply(User $actor, array $input): void
    {
        if (array_key_exists('timezone', $input)) {
            $this->profiles->update($actor, Arr::only($input, ['timezone']));
        }

        if (array_key_exists('default_country', $input) && $this->features->active(DefaultCountrySettings::FLAG)) {
            $country = $input['default_country'];

            $this->countrySettings->update(is_string($country) && trim($country) !== '' ? $country : null, $actor->id);
        }
    }
}
