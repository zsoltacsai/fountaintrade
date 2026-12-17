<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Invoices;

use FountainTrade\Core\Contracts\Features\FeatureContext;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Invoicing\Contracts\LegacyProviderPolicy;
use Illuminate\Contracts\Config\Repository;

final readonly class FeatureLegacyProviderPolicy implements LegacyProviderPolicy
{
    public const string OWN_INVOICER_LIVE_FLAG = 'invoicing.own-invoicer-live';

    public const string LEGACY_VISIBLE_FLAG = 'invoicing.legacy-providers-visible';

    public function __construct(
        private FeatureFlags $features,
        private TenantContext $tenants,
        private Repository $config,
    ) {}

    public function isLegacy(string $providerCode): bool
    {
        $codes = $this->config->get('invoicing.legacy_provider_codes', []);

        return is_array($codes) && in_array($providerCode, $codes, true);
    }

    public function hiddenForCurrentTenant(): bool
    {
        if (! $this->features->active(self::OWN_INVOICER_LIVE_FLAG, FeatureContext::platform())) {
            return false;
        }

        $tenantId = $this->tenants->currentTenantId();

        return ! $this->features->active(self::LEGACY_VISIBLE_FLAG, $tenantId === null || $tenantId === '' ? FeatureContext::platform() : new FeatureContext($tenantId));
    }

    public function selectable(string $providerCode): bool
    {
        return ! $this->isLegacy($providerCode) || ! $this->hiddenForCurrentTenant();
    }
}
