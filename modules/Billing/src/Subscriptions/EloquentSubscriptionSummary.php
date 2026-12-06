<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Subscriptions;

use FountainTrade\Billing\Contracts\SubscriptionData;
use FountainTrade\Billing\Contracts\SubscriptionSummary;
use FountainTrade\Billing\Models\Subscription;

final readonly class EloquentSubscriptionSummary implements SubscriptionSummary
{
    public function __construct(private PlatformBillingQueries $queries) {}

    public function forTenant(int $tenantId): ?SubscriptionData
    {
        return $this->queries->subscription($tenantId)?->toData();
    }

    public function forTenants(array $tenantIds): array
    {
        return array_map(
            static fn (Subscription $subscription): SubscriptionData => $subscription->toData(),
            $this->queries->subscriptions($tenantIds),
        );
    }
}
