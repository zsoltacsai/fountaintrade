<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Subscriptions;

use FountainTrade\Billing\Contracts\SubscriptionData;
use FountainTrade\Billing\Contracts\SubscriptionStatus;

final class ExpectedEntitlements
{
    public function for(?SubscriptionData $subscription): ?EntitlementState
    {
        if (! $subscription instanceof SubscriptionData) {
            return null;
        }

        return match ($subscription->status) {
            SubscriptionStatus::Active, SubscriptionStatus::Trialing, SubscriptionStatus::PastDue => EntitlementState::of($subscription->planSlug, $subscription->addons),
            SubscriptionStatus::Suspended, SubscriptionStatus::Canceled => null,
        };
    }
}
