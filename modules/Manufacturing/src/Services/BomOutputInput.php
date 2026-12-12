<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Services;

final readonly class BomOutputInput
{
    public function __construct(public int $productId, public string $quantity, public int $costShareBasisPoints = 0) {}
}
