<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Costing;

interface ComponentCostSource
{
    public const string SOURCE = 'estimate';

    /**
     * @param  list<int>  $productIds
     * @return array<int, ComponentUnitCost>
     */
    public function unitCosts(array $productIds): array;
}
