<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Contracts;

use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;

interface StockLedger
{
    /**
     * @throws MissingTenantContext
     */
    public function level(int|string $locationId, int|string $productId): ?StockLevelData;

    /**
     * @return list<StockLevelData>
     *
     * @throws MissingTenantContext
     */
    public function levelsAt(int|string $locationId): array;

    /**
     * @return list<StockMovementData>
     *
     * @throws MissingTenantContext
     */
    public function history(int|string $locationId, int|string $productId, int $limit = 20): array;

    /**
     * @throws InvalidStockMovement
     * @throws InsufficientStock
     * @throws StockQuantityOverflow
     * @throws InactiveLocation
     * @throws ProductNotInCatalog
     * @throws MissingTenantContext
     */
    public function record(StockMovementInput $movement): StockMovementData;
}
