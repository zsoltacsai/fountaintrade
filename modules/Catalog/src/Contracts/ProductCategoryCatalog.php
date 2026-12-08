<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Contracts;

interface ProductCategoryCatalog
{
    /**
     * @return list<ProductCategoryData>
     */
    public function all(): array;
}
