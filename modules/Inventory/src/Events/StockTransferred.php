<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Events;

use Carbon\CarbonImmutable;

final readonly class StockTransferred
{
    public function __construct(
        public int $tenantId,
        public int $transferId,
        public int $fromLocationId,
        public int $toLocationId,
        public int $lineCount,
        public ?int $actorId,
        public CarbonImmutable $occurredAt,
    ) {}

    /**
     * @return array{tenant_id: int, transfer_id: int, from_location_id: int, to_location_id: int, line_count: int, actor_id: int|null, occurred_at: string}
     */
    public function toAuditContext(): array
    {
        return [
            'tenant_id' => $this->tenantId,
            'transfer_id' => $this->transferId,
            'from_location_id' => $this->fromLocationId,
            'to_location_id' => $this->toLocationId,
            'line_count' => $this->lineCount,
            'actor_id' => $this->actorId,
            'occurred_at' => $this->occurredAt->toIso8601String(),
        ];
    }
}
