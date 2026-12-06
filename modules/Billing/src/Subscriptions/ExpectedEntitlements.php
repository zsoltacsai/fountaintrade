<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Subscriptions;

use FountainTrade\Billing\Contracts\SubscriptionData;
use FountainTrade\Billing\Contracts\SubscriptionStatus;

final class ExpectedEntitlements
{
    public function for(?SubscriptionData $subscription): ?EntitlementState
    {
        if (! $subscription instanceof SubscriptionData || $subscription->status !== SubscriptionStatus::Active) {
            return null;
        }

        return EntitlementState::of($subscription->planSlug, []);
    }
}
