<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Events;

use Carbon\CarbonImmutable;

final readonly class CouponCreated implements BillingAuditEvent
{
    public function __construct(
        public int $couponId,
        public string $planSlug,
        public int $codeCount,
        public int $actorId,
        public string $reason,
        public CarbonImmutable $occurredAt,
    ) {}

    public function auditAction(): string
    {
        return 'billing.coupon.created';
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
        return 'billing_coupon';
    }

    public function auditSubjectId(): int
    {
        return $this->couponId;
    }

    public function occurredAt(): CarbonImmutable
    {
        return $this->occurredAt;
    }

    /**
     * @return array{coupon_id: int, plan: string, code_count: int, actor_id: int, reason: string, occurred_at: string}
     */
    public function toAuditContext(): array
    {
        return [
            'coupon_id' => $this->couponId,
            'plan' => $this->planSlug,
            'code_count' => $this->codeCount,
            'actor_id' => $this->actorId,
            'reason' => $this->reason,
            'occurred_at' => $this->occurredAt->toIso8601String(),
        ];
    }
}
