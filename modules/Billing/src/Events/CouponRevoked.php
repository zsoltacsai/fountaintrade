<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Events;

use Carbon\CarbonImmutable;

final readonly class CouponRevoked implements BillingAuditEvent
{
    public function __construct(
        public int $couponId,
        public ?int $codeId,
        public int $actorId,
        public string $reason,
        public CarbonImmutable $occurredAt,
    ) {}

    public function auditAction(): string
    {
        return $this->codeId === null ? 'billing.coupon.deactivated' : 'billing.coupon.code_revoked';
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
        return $this->codeId === null ? 'billing_coupon' : 'billing_coupon_code';
    }

    public function auditSubjectId(): int
    {
        return $this->codeId ?? $this->couponId;
    }

    public function occurredAt(): CarbonImmutable
    {
        return $this->occurredAt;
    }

    /**
     * @return array{coupon_id: int, code_id: int|null, actor_id: int, reason: string, occurred_at: string}
     */
    public function toAuditContext(): array
    {
        return [
            'coupon_id' => $this->couponId,
            'code_id' => $this->codeId,
            'actor_id' => $this->actorId,
            'reason' => $this->reason,
            'occurred_at' => $this->occurredAt->toIso8601String(),
        ];
    }
}
