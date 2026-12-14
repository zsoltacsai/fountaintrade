<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Costing;

final readonly class BookedCosts
{
    /**
     * @param  array<int, int>  $receivedByProducts
     */
    public function __construct(
        public int $units = 0,
        public int $material = 0,
        public int $labor = 0,
        public int $overhead = 0,
        public int $credit = 0,
        public array $receivedByProducts = [],
        public ?int $laborRate = null,
        public ?int $overheadRate = null,
        public bool $hasUncostedUnits = false,
    ) {}
}
