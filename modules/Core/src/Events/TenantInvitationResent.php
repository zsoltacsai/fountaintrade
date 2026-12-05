<?php

declare(strict_types=1);

namespace FountainTrade\Core\Events;

use Carbon\CarbonImmutable;

final readonly class TenantInvitationResent
{
    /**
     * @param  list<int>  $replacedInvitationIds
     */
    public function __construct(
        public int $invitationId,
        public array $replacedInvitationIds,
        public int $tenantId,
        public int $resentBy,
        public string $role,
        public string $emailHash,
        public CarbonImmutable $occurredAt,
    ) {}

    /**
     * @return array{invitation_id: int, replaced_invitation_ids: list<int>, tenant_id: int, resent_by: int, role: string, email_hash: string, occurred_at: string}
     */
    public function toAuditContext(): array
    {
        return [
            'invitation_id' => $this->invitationId,
            'replaced_invitation_ids' => $this->replacedInvitationIds,
            'tenant_id' => $this->tenantId,
            'resent_by' => $this->resentBy,
            'role' => $this->role,
            'email_hash' => $this->emailHash,
            'occurred_at' => $this->occurredAt->toIso8601String(),
        ];
    }
}
