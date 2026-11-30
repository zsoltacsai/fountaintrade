<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Contracts;

interface ProductVariantCatalog
{
    public function find(int|string $id): ?ProductVariantData;

    public function findBySku(string $sku): ?ProductVariantData;

    /**
     * @return list<ProductVariantData>
     */
    public function forProduct(int|string $productId): array;
}
