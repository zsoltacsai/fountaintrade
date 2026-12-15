<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Contracts;

final readonly class LowStockSummary
{
    /**
     * @param  list<LowStockItem>  $items
     */
    public function __construct(
        public int $total,
        public array $items,
    ) {}
}
