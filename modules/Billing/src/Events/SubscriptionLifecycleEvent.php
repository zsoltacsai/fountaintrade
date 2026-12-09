<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Events;

use Carbon\CarbonImmutable;

final readonly class SubscriptionLifecycleEvent implements BillingAuditEvent
{
    /**
     * @param  array<string, scalar|null>  $details
     */
    public function __construct(
        public string $action,
        public int $tenantId,
        public ?string $subscriptionId,
        public ?string $previousStatus,
        public ?string $status,
        public string $source,
        public ?int $actorId,
        public ?string $reason,
        public CarbonImmutable $occurredAt,
        public array $details = [],
        public ?string $subjectType = null,
        public ?string $subjectId = null,
    ) {}

    public function auditAction(): string
    {
        return $this->action;
    }

    public function auditTenantId(): int
    {
        return $this->tenantId;
    }

    public function auditActorId(): ?int
    {
        return $this->actorId;
    }

    public function auditSubjectType(): string
    {
        return $this->subjectType ?? 'billing_subscription';
    }

    public function auditSubjectId(): ?string
    {
        return $this->subjectId ?? $this->subscriptionId;
    }

    public function occurredAt(): CarbonImmutable
    {
        return $this->occurredAt;
    }

    /**
     * @return array<string, mixed>
     */
    public function toAuditContext(): array
    {
        return [
            'tenant_id' => $this->tenantId,
            'subscription_id' => $this->subscriptionId,
            'previous_status' => $this->previousStatus,
            'status' => $this->status,
            'source' => $this->source,
            'actor_id' => $this->actorId,
            'reason' => $this->reason,
            'occurred_at' => $this->occurredAt->toIso8601String(),
            ...$this->details,
        ];
    }
}
