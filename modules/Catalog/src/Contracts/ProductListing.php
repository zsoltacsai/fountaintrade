<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Contracts;

use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;

interface ProductListing
{
    /**
     * @return list<ProductData>
     *
     * @throws CatalogUnavailable
     * @throws MissingTenantContext
     */
    public function listing(ProductListFilter $filter, ?int $afterId = null, int $limit = 50): array;

    /**
     * @throws CatalogUnavailable
     * @throws MissingTenantContext
     */
    public function countMatching(ProductListFilter $filter): int;
}
