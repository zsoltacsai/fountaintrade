<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Events;

use Carbon\CarbonImmutable;
use FountainTrade\Inventory\Contracts\StockMovementReason;

final readonly class StockChanged
{
    public function __construct(
        public int $tenantId,
        public int $locationId,
        public int $productId,
        public int $movementId,
        public string $quantityBefore,
        public string $quantityAfter,
        public string $quantityDelta,
        public StockMovementReason $reason,
        public ?int $actorId,
        public CarbonImmutable $occurredAt,
        public ?int $importRunId = null,
    ) {}

    /**
     * @return array{tenant_id: int, location_id: int, product_id: int, movement_id: int, quantity_before: string, quantity_after: string, quantity_delta: string, reason: string, actor_id: int|null, occurred_at: string, import_run_id?: int}
     */
    public function toAuditContext(): array
    {
        $context = [
            'tenant_id' => $this->tenantId,
            'location_id' => $this->locationId,
            'product_id' => $this->productId,
            'movement_id' => $this->movementId,
            'quantity_before' => $this->quantityBefore,
            'quantity_after' => $this->quantityAfter,
            'quantity_delta' => $this->quantityDelta,
            'reason' => $this->reason->value,
            'actor_id' => $this->actorId,
            'occurred_at' => $this->occurredAt->toIso8601String(),
        ];

        if ($this->importRunId !== null) {
            $context['import_run_id'] = $this->importRunId;
        }

        return $context;
    }
}
