<?php

declare(strict_types=1);

namespace FountainTrade\Core\Events;

use Carbon\CarbonImmutable;

final readonly class TenantAccessModeChanged
{
    public function __construct(
        public int $tenantId,
        public string $previousMode,
        public string $mode,
        public string $source,
        public ?int $actorId,
        public CarbonImmutable $occurredAt,
    ) {}

    /**
     * @return array{tenant_id: int, previous_mode: string, mode: string, source: string, actor_id: int|null, occurred_at: string}
     */
    public function toAuditContext(): array
    {
        return [
            'tenant_id' => $this->tenantId,
            'previous_mode' => $this->previousMode,
            'mode' => $this->mode,
            'source' => $this->source,
            'actor_id' => $this->actorId,
            'occurred_at' => $this->occurredAt->toIso8601String(),
        ];
    }
}
