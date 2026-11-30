<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Catalog;

use FountainTrade\Catalog\Contracts\ProductCatalog;
use FountainTrade\Catalog\Contracts\ProductData;
use FountainTrade\Catalog\Models\Product;

final readonly class EloquentProductCatalog implements ProductCatalog
{
    public function find(int|string $id): ?ProductData
    {
        return Product::query()->find($id)?->toData();
    }

    public function findBySku(string $sku): ?ProductData
    {
        return Product::query()->where('sku', $sku)->first()?->toData();
    }
}
