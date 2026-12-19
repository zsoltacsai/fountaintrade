<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Catalog;

use FountainTrade\Catalog\Contracts\ProductBrandCatalog;
use FountainTrade\Catalog\Contracts\ProductBrandData;
use FountainTrade\Catalog\Models\ProductBrand;

final readonly class EloquentProductBrandCatalog implements ProductBrandCatalog
{
    public function all(): array
    {
        $brands = [];

        foreach (ProductBrand::query()->orderBy('name')->orderBy('id')->get(['id', 'name']) as $brand) {
            $brands[] = new ProductBrandData($brand->id, $brand->name);
        }

        return $brands;
    }
}
