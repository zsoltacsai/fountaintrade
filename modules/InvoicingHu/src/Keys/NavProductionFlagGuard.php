<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Keys;

use FountainTrade\Core\Contracts\Features\FeatureChangeGuard;
use FountainTrade\Core\Contracts\Features\FeatureChangeRefused;
use FountainTrade\Core\Contracts\Features\FeatureScope;
use FountainTrade\Core\Contracts\Features\FeatureScopeType;
use FountainTrade\InvoicingHu\Reporting\NavReportingEnvironment;

final readonly class NavProductionFlagGuard implements FeatureChangeGuard
{
    public function __construct(private NavProductionWork $work) {}

    public function assertMayDisable(string $flag, FeatureScope $scope): void
    {
        if ($flag !== NavReportingEnvironment::PRODUCTION_FLAG) {
            return;
        }

        $open = match ($scope->type) {
            FeatureScopeType::Tenant => $this->work->openForTenant((int) $scope->id),
            FeatureScopeType::Platform => $this->work->openAnywhere(),
            FeatureScopeType::User => 0,
        };

        if ($open > 0) {
            throw FeatureChangeRefused::because($flag, (string) __('invoicing-hu::production-guard.open_work', ['count' => $open]));
        }
    }
}
