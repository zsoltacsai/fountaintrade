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

        if ($scope->type === FeatureScopeType::User) {
            throw FeatureChangeRefused::because($flag, (string) __('receipt-data::production.guard.user_scope'));
        }

        $open = $scope->type === FeatureScopeType::Tenant
            ? $this->work->openForTenant((int) $scope->id)
            : $this->work->openAnywhere();

        if ($open > 0) {
            throw FeatureChangeRefused::because($flag, (string) __('receipt-data::production.guard.open_work', ['count' => $open]));
        }
    }
}
