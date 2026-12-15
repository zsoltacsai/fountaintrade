<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Contracts;

use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;

interface StockTakes
{
    /**
     * @throws InvalidStockTake
     * @throws InactiveLocation
     * @throws MissingTenantContext
     */
    public function open(int|string $locationId, ?string $note = null, ?int $actorId = null): StockTakeData;

    /**
     * @throws InvalidStockTake
     * @throws InvalidStockMovement
     * @throws ProductNotInCatalog
     * @throws MissingTenantContext
     */
    public function count(int|string $stockTakeId, int|string $productId, string $countedQuantity): StockTakeData;

    /**
     * @throws InvalidStockTake
     * @throws InsufficientStock
     * @throws StockQuantityOverflow
     * @throws InactiveLocation
     * @throws MissingTenantContext
     */
    public function complete(int|string $stockTakeId, ?int $actorId = null): StockTakeData;

    /**
     * @throws InvalidStockTake
     * @throws MissingTenantContext
     */
    public function removeLine(int|string $stockTakeId, int|string $productId): StockTakeData;

    /**
     * @throws InvalidStockTake
     * @throws MissingTenantContext
     */
    public function cancel(int|string $stockTakeId, ?int $actorId = null): StockTakeData;

    /**
     * @throws MissingTenantContext
     */
    public function find(int|string $stockTakeId): ?StockTakeData;

    /**
     * @return list<StockTakeData>
     *
     * @throws MissingTenantContext
     */
    public function recent(int $limit = 20): array;
}
