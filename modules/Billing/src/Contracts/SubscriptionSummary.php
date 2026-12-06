<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Contracts;

interface SubscriptionSummary
{
    public function forTenant(int $tenantId): ?SubscriptionData;

    /**
     * @param  list<int>  $tenantIds
     * @return array<int, SubscriptionData>
     */
    public function forTenants(array $tenantIds): array;
}
