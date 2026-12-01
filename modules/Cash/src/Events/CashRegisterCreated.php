<?php

declare(strict_types=1);

namespace FountainTrade\Cash\Events;

use Carbon\CarbonImmutable;

final readonly class CashRegisterCreated
{
    public function __construct(
        public int $tenantId,
        public int $registerId,
        public int $locationId,
        public string $name,
        public string $currencyCode,
        public ?int $actorId,
        public CarbonImmutable $occurredAt,
    ) {}

    /**
     * @return array{tenant_id: int, register_id: int, location_id: int, name: string, currency: string, actor_id: int|null, occurred_at: string}
     */
    public function toAuditContext(): array
    {
        return [
            'tenant_id' => $this->tenantId,
            'register_id' => $this->registerId,
            'location_id' => $this->locationId,
            'name' => $this->name,
            'currency' => $this->currencyCode,
            'actor_id' => $this->actorId,
            'occurred_at' => $this->occurredAt->toIso8601String(),
        ];
    }
}
