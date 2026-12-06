<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Contracts;

interface CouponRedemption
{
    public function check(int $tenantId, string $code): bool;

    /**
     * @throws CouponRejected
     * @throws SubscriptionTenantNotFound
     */
    public function redeem(int $tenantId, string $code, int $userId): SubscriptionData;
}
