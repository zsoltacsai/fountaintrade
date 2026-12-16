<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

interface OpenOrderDeductions
{
    /**
     * @param  list<int>  $productIds
     * @return array<int, string>
     */
    public function quantitiesFor(array $productIds): array;
}
