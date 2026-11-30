<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Contracts;

use Carbon\CarbonImmutable;

final readonly class StockMovementData
{
    public function __construct(
        public int $id,
        public int $tenantId,
        public int $locationId,
        public int $productId,
        public string $quantity,
        public StockMovementReason $reason,
        public ?string $note,
        public ?int $actorId,
        public CarbonImmutable $occurredAt,
    ) {}
}
