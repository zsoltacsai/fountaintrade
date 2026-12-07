<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Events;

use Carbon\CarbonImmutable;

final readonly class CouponRedemptionRejected implements BillingAuditEvent
{
    public function __construct(
        public int $tenantId,
        public int $userId,
        public string $failure,
        public CarbonImmutable $occurredAt,
    ) {}

    public function auditAction(): string
    {
        return 'billing.coupon.redemption_rejected';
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

    public function auditSubjectId(): null
    {
        return null;
    }

    public function occurredAt(): CarbonImmutable
    {
        return $this->occurredAt;
    }

    /**
     * @return array{tenant_id: int, user_id: int, failure: string, occurred_at: string}
     */
    public function toAuditContext(): array
    {
        return [
            'tenant_id' => $this->tenantId,
            'user_id' => $this->userId,
            'failure' => $this->failure,
            'occurred_at' => $this->occurredAt->toIso8601String(),
        ];
    }
}
