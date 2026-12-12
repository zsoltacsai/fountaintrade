<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Contracts;

final readonly class BomOutputData
{
    public function __construct(
        public int $productId,
        public string $quantity,
        public int $costShareBasisPoints,
    ) {}
}
