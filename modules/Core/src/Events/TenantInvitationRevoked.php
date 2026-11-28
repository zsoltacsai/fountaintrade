<?php

declare(strict_types=1);

namespace FountainTrade\Core\Events;

final readonly class TenantInvitationRevoked
{
    public function __construct(
        public int $invitationId,
        public int $tenantId,
        public int $revokedBy,
    ) {}
}
