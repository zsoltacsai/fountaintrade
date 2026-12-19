<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Reporting;

use FountainTrade\Core\Contracts\Features\FeatureContext;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Invoicing\Contracts\NavEnvironment;
use FountainTrade\InvoicingHu\Keys\NavKeyManager;
use FountainTrade\InvoicingHu\Keys\NavProductionApprovals;

final readonly class NavReportingEnvironment
{
    public const string PRODUCTION_FLAG = 'invoicing-hu.nav-production';

    public function __construct(
        private FeatureFlags $features,
        private NavProductionApprovals $approvals,
    ) {}

    public function enabled(int|string $tenantId): bool
    {
        return $this->features->active(NavKeyManager::FLAG, new FeatureContext($tenantId));
    }

    public function for(int|string $tenantId): NavEnvironment
    {
        if (config('invoicing-hu.nav.production_enabled') === true
            && $this->features->active(self::PRODUCTION_FLAG, new FeatureContext($tenantId))
            && $this->approvals->isApproved((int) $tenantId)) {
            return NavEnvironment::Production;
        }

        return NavEnvironment::Test;
    }
}
