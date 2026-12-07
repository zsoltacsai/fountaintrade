<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Events;

use Carbon\CarbonImmutable;

final readonly class StockThresholdChanged
{
    public function __construct(
        public int $tenantId,
        public int $locationId,
        public int $productId,
        public int $thresholdId,
        public ?string $minQuantityBefore,
        public ?string $minQuantityAfter,
        public ?int $actorId,
        public CarbonImmutable $occurredAt,
    ) {}

    /**
     * @return array{tenant_id: int, location_id: int, product_id: int, min_quantity_before: string|null, min_quantity_after: string|null, actor_id: int|null, occurred_at: string}
     */
    public function toAuditContext(): array
    {
        return [
            'tenant_id' => $this->tenantId,
            'location_id' => $this->locationId,
            'product_id' => $this->productId,
            'min_quantity_before' => $this->minQuantityBefore,
            'min_quantity_after' => $this->minQuantityAfter,
            'actor_id' => $this->actorId,
            'occurred_at' => $this->occurredAt->toIso8601String(),
        ];
    }
}
