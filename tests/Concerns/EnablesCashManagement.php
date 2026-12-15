<?php

declare(strict_types=1);

namespace Tests\Concerns;

use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Entitlements\PlanSlug;

trait EnablesCashManagement
{
    protected function enableCashManagement(int $tenantId, PlanSlug $plan = PlanSlug::Business): void
    {
        $this->app->make(Entitlements::class)->assignPlanForTenant($tenantId, $plan);
        $this->enableFeature('cash-management.sessions');
    }
}
