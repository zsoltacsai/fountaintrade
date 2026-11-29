<?php

declare(strict_types=1);

namespace FountainTrade\Core\Events;

use Carbon\CarbonImmutable;

final readonly class TenantInvitationAccepted
{
    public function __construct(
        public int $invitationId,
        public int $tenantId,
        public int $userId,
        public string $role,
        public CarbonImmutable $occurredAt,
    ) {}

    /**
     * @return array{invitation_id: int, tenant_id: int, user_id: int, role: string, occurred_at: string}
     */
    public function toAuditContext(): array
    {
        return [
            'invitation_id' => $this->invitationId,
            'tenant_id' => $this->tenantId,
            'user_id' => $this->userId,
            'role' => $this->role,
            'occurred_at' => $this->occurredAt->toIso8601String(),
        ];
    }
}
