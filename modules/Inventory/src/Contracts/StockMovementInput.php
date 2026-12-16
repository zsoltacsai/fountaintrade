<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Contracts;

final readonly class StockMovementInput
{
    /**
     * @param  list<StockLotQuantity>  $lots
     */
    public function __construct(
        public int $locationId,
        public int $productId,
        public string $quantity,
        public StockMovementReason $reason,
        public ?string $note = null,
        public ?int $actorId = null,
        public ?int $importRunId = null,
        public bool $allowNegative = false,
        public array $lots = [],
        public ?string $sourceType = null,
        public ?int $sourceId = null,
        public bool $allowNegativeProduction = false,
    ) {}
}
