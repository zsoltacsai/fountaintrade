<?php

declare(strict_types=1);

namespace FountainTrade\Core\Events;

use Carbon\CarbonImmutable;

final readonly class TwoFactorReset
{
    public function __construct(
        public int $tenantId,
        public int $userId,
        public int $actorId,
        public CarbonImmutable $occurredAt,
    ) {}

    /**
     * @return array{tenant_id: int, user_id: int, actor_id: int}
     */
    public function toAuditContext(): array
    {
        return ['tenant_id' => $this->tenantId, 'user_id' => $this->userId, 'actor_id' => $this->actorId];
    }
}
