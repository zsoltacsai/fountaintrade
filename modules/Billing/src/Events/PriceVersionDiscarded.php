<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Events;

use Carbon\CarbonImmutable;

final readonly class PriceVersionDiscarded implements BillingAuditEvent
{
    public function __construct(
        public int $priceVersion,
        public int $actorId,
        public string $reason,
        public CarbonImmutable $occurredAt,
    ) {}

    public function auditAction(): string
    {
        return 'billing.price_version.discarded';
    }

    public function auditTenantId(): ?int
    {
        return null;
    }

    public function auditActorId(): int
    {
        return $this->actorId;
    }

    public function auditSubjectType(): string
    {
        return 'billing_price_version';
    }

    public function auditSubjectId(): int
    {
        return $this->priceVersion;
    }

    public function occurredAt(): CarbonImmutable
    {
        return $this->occurredAt;
    }

    /**
     * @return array{price_version: int, actor_id: int, reason: string, occurred_at: string}
     */
    public function toAuditContext(): array
    {
        return [
            'price_version' => $this->priceVersion,
            'actor_id' => $this->actorId,
            'reason' => $this->reason,
            'occurred_at' => $this->occurredAt->toIso8601String(),
        ];
    }
}
