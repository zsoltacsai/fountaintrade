<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Events;

use Carbon\CarbonImmutable;

final readonly class SubscriptionGranted implements BillingAuditEvent
{
    public function __construct(
        public int $tenantId,
        public string $subscriptionId,
        public string $planSlug,
        public ?string $previousPlanSlug,
        public ?string $previousStatus,
        public ?CarbonImmutable $compedUntil,
        public int $actorId,
        public string $reason,
        public CarbonImmutable $occurredAt,
    ) {}

    public function auditAction(): string
    {
        return 'billing.subscription.granted';
    }

    public function auditTenantId(): int
    {
        return $this->tenantId;
    }

    public function auditActorId(): int
    {
        return $this->actorId;
    }

    public function auditSubjectType(): string
    {
        return 'billing_subscription';
    }

    public function auditSubjectId(): string
    {
        return $this->subscriptionId;
    }

    public function occurredAt(): CarbonImmutable
    {
        return $this->occurredAt;
    }

    /**
     * @return array{tenant_id: int, subscription_id: string, plan: string, previous_plan: string|null, previous_status: string|null, comped_until: string|null, actor_id: int, reason: string, occurred_at: string}
     */
    public function toAuditContext(): array
    {
        return [
            'tenant_id' => $this->tenantId,
            'subscription_id' => $this->subscriptionId,
            'plan' => $this->planSlug,
            'previous_plan' => $this->previousPlanSlug,
            'previous_status' => $this->previousStatus,
            'comped_until' => $this->compedUntil?->toIso8601String(),
            'actor_id' => $this->actorId,
            'reason' => $this->reason,
            'occurred_at' => $this->occurredAt->toIso8601String(),
        ];
    }
}
