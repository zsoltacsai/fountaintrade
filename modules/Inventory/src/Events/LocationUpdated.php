<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Events;

use Carbon\CarbonImmutable;

final readonly class LocationUpdated
{
    public function __construct(
        public int $tenantId,
        public int $locationId,
        public string $code,
        public string $name,
        public bool $active,
        public ?int $actorId,
        public CarbonImmutable $occurredAt,
    ) {}

    /**
     * @return array{tenant_id: int, location_id: int, code: string, name: string, active: bool, actor_id: int|null, occurred_at: string}
     */
    public function toAuditContext(): array
    {
        return [
            'tenant_id' => $this->tenantId,
            'location_id' => $this->locationId,
            'code' => $this->code,
            'name' => $this->name,
            'active' => $this->active,
            'actor_id' => $this->actorId,
            'occurred_at' => $this->occurredAt->toIso8601String(),
        ];
    }
}
