<?php

declare(strict_types=1);

namespace FountainTrade\Core\Events;

final readonly class TenantInvitationAccepted
{
    public function __construct(
        public int $invitationId,
        public int $tenantId,
        public int $userId,
        public string $role,
    ) {}
}
