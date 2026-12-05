<?php

declare(strict_types=1);

namespace FountainTrade\Core\Events;

use Carbon\CarbonImmutable;

final readonly class TenantInvitationCreated
{
    public function __construct(
        public int $invitationId,
        public int $tenantId,
        public ?int $invitedBy,
        public string $role,
        public CarbonImmutable $occurredAt,
        public ?string $emailHash = null,
    ) {}

    /**
     * @return array{invitation_id: int, tenant_id: int, invited_by: int|null, role: string, occurred_at: string, email_hash?: string}
     */
    public function toAuditContext(): array
    {
        return [
            'invitation_id' => $this->invitationId,
            'tenant_id' => $this->tenantId,
            'invited_by' => $this->invitedBy,
            'role' => $this->role,
            'occurred_at' => $this->occurredAt->toIso8601String(),
            ...($this->emailHash === null ? [] : ['email_hash' => $this->emailHash]),
        ];
    }
}
