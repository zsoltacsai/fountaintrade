<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Events;

use Carbon\CarbonImmutable;

final readonly class ConnectionChanged
{
    public function __construct(
        public int $tenantId,
        public int $connectionId,
        public string $action,
        public string $connector,
        public string $status,
        public string $mode,
        public ?string $reason,
        public ?int $actorId,
        public CarbonImmutable $occurredAt,
    ) {}

    /**
     * @return array{tenant_id: int, connection_id: int, connector: string, status: string, mode: string, reason: string|null, actor_id: int|null, occurred_at: string}
     */
    public function toAuditContext(): array
    {
        return [
            'tenant_id' => $this->tenantId,
            'connection_id' => $this->connectionId,
            'connector' => $this->connector,
            'status' => $this->status,
            'mode' => $this->mode,
            'reason' => $this->reason,
            'actor_id' => $this->actorId,
            'occurred_at' => $this->occurredAt->toIso8601String(),
        ];
    }
}
