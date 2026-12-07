<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Events;

use Carbon\CarbonImmutable;

final readonly class CouponRedeemed implements BillingAuditEvent
{
    public function __construct(
        public int $tenantId,
        public int $couponId,
        public int $codeId,
        public string $planSlug,
        public int $userId,
        public CarbonImmutable $occurredAt,
    ) {}

    public function auditAction(): string
    {
        return 'billing.coupon.redeemed';
    }

    public function auditTenantId(): int
    {
        return $this->tenantId;
    }

    public function auditActorId(): int
    {
        return $this->userId;
    }

    public function auditSubjectType(): string
    {
        return 'billing_coupon_code';
    }

    public function auditSubjectId(): int
    {
        return $this->codeId;
    }

    public function occurredAt(): CarbonImmutable
    {
        return $this->occurredAt;
    }

    /**
     * @return array{tenant_id: int, coupon_id: int, code_id: int, plan: string, user_id: int, occurred_at: string}
     */
    public function toAuditContext(): array
    {
        return [
            'tenant_id' => $this->tenantId,
            'coupon_id' => $this->couponId,
            'code_id' => $this->codeId,
            'plan' => $this->planSlug,
            'user_id' => $this->userId,
            'occurred_at' => $this->occurredAt->toIso8601String(),
        ];
    }
}
