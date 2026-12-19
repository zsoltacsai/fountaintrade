<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Stock;

final readonly class StockFinding
{
    /**
     * @param  array<string, string|int>  $metrics  numbers only, never free text
     */
    public function __construct(
        public FindingKind $kind,
        public FindingSeverity $severity,
        public int $locationId,
        public int $productId,
        public array $metrics = [],
    ) {}

    public function key(): string
    {
        return $this->kind->value.':'.$this->locationId.':'.$this->productId;
    }
}
