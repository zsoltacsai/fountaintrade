<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Events;

use Carbon\CarbonImmutable;
use FountainTrade\Inventory\Contracts\StockTakeStatus;

final readonly class StockTakeStatusChanged
{
    public function __construct(
        public int $tenantId,
        public int $stockTakeId,
        public int $locationId,
        public StockTakeStatus $status,
        public int $lineCount,
        public int $adjustedCount,
        public ?int $actorId,
        public CarbonImmutable $occurredAt,
    ) {}

    /**
     * @return array{tenant_id: int, stock_take_id: int, location_id: int, status: string, line_count: int, adjusted_count: int, actor_id: int|null, occurred_at: string}
     */
    public function toAuditContext(): array
    {
        return [
            'tenant_id' => $this->tenantId,
            'stock_take_id' => $this->stockTakeId,
            'location_id' => $this->locationId,
            'status' => $this->status->value,
            'line_count' => $this->lineCount,
            'adjusted_count' => $this->adjustedCount,
            'actor_id' => $this->actorId,
            'occurred_at' => $this->occurredAt->toIso8601String(),
        ];
    }
}
