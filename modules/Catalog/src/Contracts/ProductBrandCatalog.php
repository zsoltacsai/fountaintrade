<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Contracts;

interface ProductBrandCatalog
{
    /**
     * @return list<ProductBrandData>
     */
    public function all(): array;
}
