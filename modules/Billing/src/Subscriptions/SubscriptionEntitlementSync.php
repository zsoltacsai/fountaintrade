<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Subscriptions;

use FountainTrade\Billing\Contracts\SubscriptionData;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Tenancy\TenantDirectory;

final readonly class SubscriptionEntitlementSync
{
    public function __construct(
        private ExpectedEntitlements $expected,
        private TenantDirectory $directory,
        private Entitlements $entitlements,
    ) {}

    public function sync(SubscriptionData $subscription, int $subscriptionId, SubscriptionTransition $transition, string $actor): bool
    {
        $expected = $this->expected->for($subscription);

        if (! $expected instanceof EntitlementState) {
            return false;
        }

        $detail = $this->directory->find($subscription->tenantId);

        if ($detail !== null && $detail->summary->planSlug !== null
            && EntitlementState::of($detail->summary->planSlug, $detail->addons)->equals($expected)) {
            return false;
        }

        $this->entitlements->assignPlanForTenant(
            $subscription->tenantId,
            $expected->planSlug,
            $expected->addons,
            $actor,
            sprintf('billing:subscription:%d:%s', $subscriptionId, $transition->value),
        );

        return true;
    }
}
