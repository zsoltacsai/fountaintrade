<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Contracts;

use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;

interface ProductPriceHistory
{
    /**
     * @return list<PriceChangeData>
     *
     * @throws MissingTenantContext
     */
    public function forProduct(int|string $productId, int $limit = 20): array;
}
