<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Events;

use Carbon\CarbonImmutable;

final readonly class ProductionOrderChanged
{
    public function __construct(
        public string $action,
        public int $tenantId,
        public int $orderId,
        public int $number,
        public string $status,
        public ?string $previousStatus,
        public int $productId,
        public int $locationId,
        public string $plannedQuantity,
        public string $completedQuantity,
        public ?int $actorId,
        public CarbonImmutable $occurredAt,
    ) {}

    /**
     * @return array<string, int|string|null>
     */
    public function toAuditContext(): array
    {
        return [
            'action' => $this->action,
            'tenant_id' => $this->tenantId,
            'order_id' => $this->orderId,
            'number' => $this->number,
            'status' => $this->status,
            'previous_status' => $this->previousStatus,
            'product_id' => $this->productId,
            'location_id' => $this->locationId,
            'planned_quantity' => $this->plannedQuantity,
            'completed_quantity' => $this->completedQuantity,
            'actor_id' => $this->actorId,
            'occurred_at' => $this->occurredAt->toIso8601String(),
        ];
    }
}
