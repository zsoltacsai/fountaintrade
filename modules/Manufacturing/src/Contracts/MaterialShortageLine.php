<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Contracts;

final readonly class MaterialShortageLine
{
    /**
     * @param  list<int>  $orderIds
     */
    public function __construct(
        public int $productId,
        public int $locationId,
        public string $requiredQuantity,
        public string $freeQuantity,
        public string $shortageQuantity,
        public ?string $neededBy,
        public array $orderIds,
    ) {}
}
