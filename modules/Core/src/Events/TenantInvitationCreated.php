<?php

declare(strict_types=1);

namespace FountainTrade\Core\Events;

final readonly class TenantInvitationCreated
{
    public function __construct(
        public int $invitationId,
        public int $tenantId,
        public ?int $invitedBy,
        public string $role,
    ) {}
}
