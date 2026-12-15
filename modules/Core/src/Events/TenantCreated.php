<?php

declare(strict_types=1);

namespace FountainTrade\Core\Events;

use Carbon\CarbonImmutable;

final readonly class TenantCreated
{
    public function __construct(
        public int $tenantId,
        public int $userId,
        public string $countryCode,
        public CarbonImmutable $occurredAt,
        public ?string $planSlug = null,
        public ?string $referralCode = null,
    ) {}

    /**
     * @return array{tenant_id: int, user_id: int, country_code: string, occurred_at: string}
     */
    public function toAuditContext(): array
    {
        return [
            'tenant_id' => $this->tenantId,
            'user_id' => $this->userId,
            'country_code' => $this->countryCode,
            'occurred_at' => $this->occurredAt->toIso8601String(),
        ];
    }
}
