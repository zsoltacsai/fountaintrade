<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Contracts;

use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;

interface StockLots
{
    /**
     * @return list<StockLotData>
     *
     * @throws MissingTenantContext
     */
    public function forProduct(int|string $locationId, int|string $productId): array;

    /**
     * @return list<StockLotData>
     *
     * @throws MissingTenantContext
     */
    public function expiring(string $onOrBefore, int|string|null $locationId = null, int $limit = 500): array;
}
