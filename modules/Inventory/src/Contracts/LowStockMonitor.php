<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Contracts;

use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;

interface LowStockMonitor
{
    /**
     * @throws MissingTenantContext
     */
    public function threshold(int|string $locationId, int|string $productId): ?string;

    /**
     * @throws InvalidStockMovement
     * @throws InactiveLocation
     * @throws ProductNotInCatalog
     * @throws MissingTenantContext
     */
    public function setThreshold(int|string $locationId, int|string $productId, ?string $minQuantity, ?int $actorId = null): void;

    /**
     * @return list<LowStockItem>
     *
     * @throws MissingTenantContext
     */
    public function lowStock(int|string|null $locationId = null): array;

    /**
     * The $limit most urgent low stock items (lowest stock relative to the minimum first) and the total number of low stock items.
     *
     * @throws MissingTenantContext
     */
    public function mostUrgent(int $limit): LowStockSummary;
}
