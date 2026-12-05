<?php

declare(strict_types=1);

namespace FountainTrade\Core\Events;

use Carbon\CarbonImmutable;

final readonly class TenantInvitationRevoked
{
    public function __construct(
        public int $invitationId,
        public int $tenantId,
        public int $revokedBy,
        public CarbonImmutable $occurredAt,
        public ?string $emailHash = null,
    ) {}

    /**
     * @return array{invitation_id: int, tenant_id: int, revoked_by: int, occurred_at: string, email_hash?: string}
     */
    public function toAuditContext(): array
    {
        return [
            'invitation_id' => $this->invitationId,
            'tenant_id' => $this->tenantId,
            'revoked_by' => $this->revokedBy,
            'occurred_at' => $this->occurredAt->toIso8601String(),
            ...($this->emailHash === null ? [] : ['email_hash' => $this->emailHash]),
        ];
    }
}
