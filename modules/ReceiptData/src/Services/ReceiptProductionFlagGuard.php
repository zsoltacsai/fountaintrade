<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Services;

use FountainTrade\Core\Contracts\Features\FeatureChangeGuard;
use FountainTrade\Core\Contracts\Features\FeatureChangeRefused;
use FountainTrade\Core\Contracts\Features\FeatureScope;
use FountainTrade\Core\Contracts\Features\FeatureScopeType;

final readonly class ReceiptProductionFlagGuard implements FeatureChangeGuard
{
    public function __construct(private ReceiptProductionWork $work) {}

    public function assertMayDisable(string $flag, FeatureScope $scope): void
    {
        if ($flag !== NavReceiptEndpoint::PRODUCTION_FEATURE) {
            return;
        }

        $open = match ($scope->type) {
            FeatureScopeType::Tenant => $this->work->openForTenant((int) $scope->id),
            FeatureScopeType::Platform => $this->work->openAnywhere(),
            FeatureScopeType::User => 0,
        };

        if ($open > 0) {
            throw FeatureChangeRefused::because($flag, (string) __('receipt-data::production.guard.open_work', ['count' => $open]));
        }
    }
}
