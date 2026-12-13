<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Costing;

final readonly class CostBreakdown
{
    public function __construct(
        public string $currencyCode,
        public int $material,
        public int $labor,
        public int $overhead,
        public int $byProductCredit,
        public ?string $unitCost,
        public bool $incomplete,
        public string $source,
        public int $ruleVersion = 0,
    ) {}

    public function total(): int
    {
        return $this->material + $this->labor + $this->overhead;
    }
}
