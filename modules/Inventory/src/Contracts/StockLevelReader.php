<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Contracts;

use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;

interface StockLevelReader
{
    /**
     * @param  list<int|string>  $productIds
     * @param  list<int|string>|null  $locationIds
     * @return list<StockLevelData>
     *
     * @throws MissingTenantContext
     */
    public function levelsFor(array $productIds, ?array $locationIds = null): array;
}
