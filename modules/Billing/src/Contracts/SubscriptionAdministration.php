<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Contracts;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Entitlements\PlanNotFound;

interface SubscriptionAdministration
{
    /**
     * @throws PlanNotFound
     * @throws SubscriptionTenantNotFound
     * @throws InvalidSubscriptionTransition
     */
    public function grantComped(
        int $tenantId,
        string $planSlug,
        ?CarbonImmutable $compedUntil,
        int $actorId,
        string $reason,
    ): SubscriptionData;

    /**
     * @throws SubscriptionTenantNotFound
     * @throws InvalidSubscriptionTransition
     */
    public function cancel(int $tenantId, int $actorId, string $reason): SubscriptionData;

    /**
     * @throws SubscriptionTenantNotFound
     * @throws InvalidSubscriptionTransition
     */
    public function suspend(int $tenantId, int $actorId, string $reason): SubscriptionData;

    /**
     * @throws SubscriptionTenantNotFound
     * @throws InvalidSubscriptionTransition
     */
    public function reactivate(int $tenantId, int $actorId, string $reason): SubscriptionData;
}
