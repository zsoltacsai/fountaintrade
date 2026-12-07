<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Subscriptions;

use FountainTrade\Billing\Contracts\SubscriptionData;
use FountainTrade\Billing\Contracts\SubscriptionStatus;
use FountainTrade\Core\Contracts\Tenancy\TenantAccess;
use FountainTrade\Core\Contracts\Tenancy\TenantAccessMode;

final readonly class AccessModeSync
{
    public const string ENFORCEMENT_FLAG = TenantAccess::ENFORCEMENT_FLAG;

    public function __construct(private TenantAccess $access) {}

    public static function desiredMode(SubscriptionStatus $status): TenantAccessMode
    {
        return match ($status) {
            SubscriptionStatus::Suspended, SubscriptionStatus::Canceled => TenantAccessMode::ReadOnly,
            default => TenantAccessMode::Full,
        };
    }

    public function apply(SubscriptionData $subscription, string $source, ?int $actorId = null): bool
    {
        return $this->access->set($subscription->tenantId, self::desiredMode($subscription->status), $source, $actorId);
    }
}
