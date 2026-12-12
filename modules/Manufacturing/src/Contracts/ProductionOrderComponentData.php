<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Contracts;

final readonly class ProductionOrderComponentData
{
    public function __construct(
        public int $productId,
        public string $requiredQuantity,
        public string $consumedQuantity,
        public int $lossBasisPoints,
    ) {}
}
