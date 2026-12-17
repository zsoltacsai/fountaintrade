<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Contracts;

interface ProductCategoryPaths
{
    /**
     * @return list<ProductCategoryData>|null
     */
    public function forProduct(int|string $productId): ?array;

    /**
     * @param  list<int|string>  $productIds
     * @return array<int, list<ProductCategoryData>>
     */
    public function forProducts(array $productIds): array;
}
