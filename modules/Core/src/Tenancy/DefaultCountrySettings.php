<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tenancy;

use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Countries\CountryRepository;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantDefaultCountry;
use FountainTrade\Core\Models\Tenant;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

final readonly class DefaultCountrySettings
{
    public const string FLAG = 'core.default-country';

    public const string VIEW_PERMISSION = 'core.settings.view';

    public const string MANAGE_PERMISSION = 'core.settings.manage';

    public function __construct(
        private FeatureFlags $features,
        private TenantContext $tenantContext,
        private TenantDefaultCountry $effective,
        private CountryRepository $countries,
        private AuditLog $audit,
    ) {}

    /**
     * @return array{default_country: string|null, effective_default_country: string, company_country: string}
     */
    public function current(): array
    {
        $this->authorize(self::VIEW_PERMISSION);

        return $this->snapshot($this->tenant());
    }

    /**
     * @return array{default_country: string|null, effective_default_country: string, company_country: string}
     */
    public function update(?string $country, ?int $actorId): array
    {
        $this->authorize(self::MANAGE_PERMISSION);

        $code = $country === null ? null : strtoupper(trim($country));

        if ($code !== null && $this->countries->find($code) === null) {
            throw new InvalidArgumentException(sprintf('Unknown country [%s].', $code));
        }

        $tenant = $this->tenant();
        $settings = $tenant->settings ?? [];
        $previous = $settings[TenantDefaultCountry::SETTING] ?? null;

        if ($code === null) {
            unset($settings[TenantDefaultCountry::SETTING]);
        } else {
            $settings[TenantDefaultCountry::SETTING] = $code;
        }

        $tenant->forceFill(['settings' => $settings])->save();

        $this->audit->record(new AuditEntry(
            action: 'tenant.settings.updated',
            tenantId: $tenant->id,
            actorId: $actorId,
            subjectType: 'tenant',
            subjectId: $tenant->id,
            context: [
                'previous_default_country' => is_string($previous) ? $previous : null,
                'default_country' => $code,
            ],
        ));

        return $this->snapshot($tenant);
    }

    /**
     * @throws AccessDeniedHttpException
     */
    private function authorize(string $permission): void
    {
        $tenantId = $this->tenantContext->currentTenantId();

        if ($tenantId === null || $tenantId === '' || ! $this->features->active(self::FLAG)) {
            throw new AccessDeniedHttpException(__('core::default-country.errors.unavailable'));
        }

        Gate::authorize($permission);
    }

    private function tenant(): Tenant
    {
        $tenantId = $this->tenantContext->currentTenantId();
        $tenant = $tenantId === null ? null : Tenant::query()->find($tenantId);

        if (! $tenant instanceof Tenant) {
            throw MissingTenantContext::forModel(Tenant::class);
        }

        return $tenant;
    }

    /**
     * @return array{default_country: string|null, effective_default_country: string, company_country: string}
     */
    private function snapshot(Tenant $tenant): array
    {
        $configured = $tenant->settings[TenantDefaultCountry::SETTING] ?? null;

        return [
            'default_country' => is_string($configured) ? $configured : null,
            'effective_default_country' => $this->effective->forTenant($tenant->id),
            'company_country' => $tenant->country_code,
        ];
    }
}
