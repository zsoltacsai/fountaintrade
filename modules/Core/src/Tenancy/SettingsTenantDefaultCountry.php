<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tenancy;

use FountainTrade\Core\Contracts\Countries\CountryRepository;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantDefaultCountry;
use FountainTrade\Core\Models\Tenant;

final class SettingsTenantDefaultCountry implements TenantDefaultCountry
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly CountryRepository $countries,
    ) {}

    public function current(): string
    {
        $tenantId = $this->tenantContext->currentTenantId();

        if ($tenantId === null || ! ctype_digit($tenantId)) {
            return self::FALLBACK;
        }

        return $this->forTenant((int) $tenantId);
    }

    public function forTenant(int $tenantId): string
    {
        $tenant = Tenant::query()->find($tenantId);

        if (! $tenant instanceof Tenant) {
            return self::FALLBACK;
        }

        $configured = is_array($tenant->settings) ? ($tenant->settings[self::SETTING] ?? null) : null;

        if (is_string($configured) && $this->countries->find($configured) !== null) {
            return strtoupper(trim($configured));
        }

        return $this->countries->find($tenant->country_code) !== null ? $tenant->country_code : self::FALLBACK;
    }
}
