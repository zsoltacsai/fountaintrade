<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

final readonly class NoOpenOrderDeductions implements OpenOrderDeductions
{
    public function quantitiesFor(array $productIds): array
    {
        return [];
    }
}
