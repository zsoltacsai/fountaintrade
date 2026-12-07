<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Lifecycle;

use Carbon\CarbonImmutable;
use FountainTrade\Billing\Contracts\BillingMode;
use FountainTrade\Billing\Contracts\SubscriptionData;
use FountainTrade\Billing\Contracts\SubscriptionStatus;
use FountainTrade\Billing\Contracts\SubscriptionSummary;
use FountainTrade\Billing\Subscriptions\AccessModeSync;
use FountainTrade\Core\Contracts\Features\FeatureContext;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;

final readonly class BannerData
{
    public function __construct(
        private TenantContext $tenant,
        private SubscriptionSummary $summaries,
        private FeatureFlags $features,
    ) {}

    /**
     * @return array{kind: string, ends_at: string|null, days_left: int|null}|null
     */
    public function current(): ?array
    {
        $tenantId = $this->tenant->currentTenantId();

        if ($tenantId === null || ! $this->features->active('billing.subscriptions', new FeatureContext($tenantId))) {
            return null;
        }

        $subscription = $this->summaries->forTenant((int) $tenantId);

        if (! $subscription instanceof SubscriptionData) {
            return null;
        }

        $enforcement = $this->features->active(AccessModeSync::ENFORCEMENT_FLAG, new FeatureContext($tenantId));

        return match (true) {
            $subscription->status === SubscriptionStatus::Trialing => $this->banner('trial', $subscription->trialEndsAt),
            $subscription->status === SubscriptionStatus::PastDue => $this->banner('grace', $subscription->graceEndsAt),
            $enforcement && AccessModeSync::desiredMode($subscription->status)->value === 'read_only' => $this->banner('read_only', $subscription->readOnlySince),
            $subscription->billingMode === BillingMode::Comped && $subscription->compedUntil?->lessThanOrEqualTo(CarbonImmutable::now()->addDays(30)) === true => $this->banner('comped', $subscription->compedUntil),
            default => null,
        };
    }

    /**
     * @return array{kind: string, ends_at: string|null, days_left: int|null}
     */
    private function banner(string $kind, ?CarbonImmutable $at): array
    {
        return [
            'kind' => $kind,
            'ends_at' => $at?->toIso8601String(),
            'days_left' => $at instanceof CarbonImmutable && $at->isFuture() ? (int) ceil(CarbonImmutable::now()->diffInDays($at)) : null,
        ];
    }
}
