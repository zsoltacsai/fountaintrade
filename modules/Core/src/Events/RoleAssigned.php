<?php

declare(strict_types=1);

namespace FountainTrade\Core\Events;

use Carbon\CarbonImmutable;

final readonly class RoleAssigned
{
    public function __construct(
        public int $tenantId,
        public int $userId,
        public string $role,
        public bool $systemRole,
        public ?int $actorId,
        public CarbonImmutable $occurredAt,
    ) {}

    /**
     * @return array{tenant_id: int, user_id: int, role: string, system_role: bool, actor_id: int|null, occurred_at: string}
     */
    public function toAuditContext(): array
    {
        return [
            'tenant_id' => $this->tenantId,
            'user_id' => $this->userId,
            'role' => $this->role,
            'system_role' => $this->systemRole,
            'actor_id' => $this->actorId,
            'occurred_at' => $this->occurredAt->toIso8601String(),
        ];
    }
}
