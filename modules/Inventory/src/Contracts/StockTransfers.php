<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Contracts;

use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;

interface StockTransfers
{
    /**
     * @throws InvalidStockTransfer
     * @throws InvalidStockMovement
     * @throws InsufficientStock
     * @throws StockQuantityOverflow
     * @throws InactiveLocation
     * @throws ProductNotInCatalog
     * @throws MissingTenantContext
     */
    public function transfer(StockTransferInput $input): StockTransferData;

    /**
     * @throws MissingTenantContext
     */
    public function find(int|string $id): ?StockTransferData;

    /**
     * @return list<StockTransferData>
     *
     * @throws MissingTenantContext
     */
    public function recent(int $limit = 20): array;
}
