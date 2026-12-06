<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Subscriptions;

use FountainTrade\Billing\Models\Subscription;
use FountainTrade\Billing\Models\SubscriptionEvent;

final class PlatformBillingQueries
{
    public function subscription(int $tenantId): ?Subscription
    {
        return Subscription::withoutTenantScope()->where('tenant_id', $tenantId)->first();
    }

    /**
     * @param  list<int>  $tenantIds
     * @return array<int, Subscription>
     */
    public function subscriptions(array $tenantIds): array
    {
        if ($tenantIds === []) {
            return [];
        }

        return Subscription::withoutTenantScope()
            ->whereIn('tenant_id', $tenantIds)
            ->get()
            ->keyBy('tenant_id')
            ->all();
    }

    /**
     * @return list<SubscriptionEvent>
     */
    public function events(int $tenantId, int $limit = 50): array
    {
        return array_values(SubscriptionEvent::withoutTenantScope()
            ->where('tenant_id', $tenantId)
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->all());
    }
}
