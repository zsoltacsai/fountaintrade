<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Events;

use Carbon\CarbonImmutable;

final readonly class PriceVersionCreated implements BillingAuditEvent
{
    public function __construct(
        public int $priceVersion,
        public int $itemCount,
        public int $actorId,
        public string $reason,
        public CarbonImmutable $occurredAt,
    ) {}

    public function auditAction(): string
    {
        return 'billing.price_version.created';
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
     * @return array{price_version: int, item_count: int, actor_id: int, reason: string, occurred_at: string}
     */
    public function toAuditContext(): array
    {
        return [
            'price_version' => $this->priceVersion,
            'item_count' => $this->itemCount,
            'actor_id' => $this->actorId,
            'reason' => $this->reason,
            'occurred_at' => $this->occurredAt->toIso8601String(),
        ];
    }
}
