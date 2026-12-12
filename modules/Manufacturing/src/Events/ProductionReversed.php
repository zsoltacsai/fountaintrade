<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Events;

use Carbon\CarbonImmutable;

final readonly class ProductionReversed
{
    /**
     * @param  list<int>  $stockMovementIds
     */
    public function __construct(
        public int $tenantId,
        public int $completionId,
        public int $reversesId,
        public int $orderId,
        public int $productId,
        public int $locationId,
        public string $goodQuantity,
        public string $scrapQuantity,
        public array $stockMovementIds,
        public ?int $actorId,
        public CarbonImmutable $occurredAt,
    ) {}

    /**
     * @return array<string, int|string|list<int>|null>
     */
    public function toAuditContext(): array
    {
        return [
            'tenant_id' => $this->tenantId,
            'completion_id' => $this->completionId,
            'reverses_id' => $this->reversesId,
            'order_id' => $this->orderId,
            'product_id' => $this->productId,
            'location_id' => $this->locationId,
            'good_quantity' => $this->goodQuantity,
            'scrap_quantity' => $this->scrapQuantity,
            'stock_movement_ids' => $this->stockMovementIds,
            'actor_id' => $this->actorId,
            'occurred_at' => $this->occurredAt->toIso8601String(),
        ];
    }
}
