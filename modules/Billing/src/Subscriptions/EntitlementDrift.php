<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Subscriptions;

use FountainTrade\Billing\Contracts\SubscriptionData;

final readonly class EntitlementDrift
{
    public function __construct(private ExpectedEntitlements $expected) {}

    /**
     * @param  list<string>|null  $actualAddons  null when only the plan is known
     */
    public function check(?SubscriptionData $subscription, ?string $actualPlan, ?array $actualAddons = null): ?EntitlementDriftReport
    {
        $expected = $this->expected->for($subscription);

        if (! $expected instanceof EntitlementState) {
            return null;
        }

        $actual = $actualPlan === null ? null : EntitlementState::of($actualPlan, $actualAddons ?? $expected->addons);

        if ($actual instanceof EntitlementState && $actual->equals($expected)) {
            return null;
        }

        return new EntitlementDriftReport($expected, $actual);
    }
}
