<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Catalog;

use FountainTrade\Catalog\Contracts\ProductCategoryCatalog;
use FountainTrade\Catalog\Contracts\ProductCategoryData;
use FountainTrade\Catalog\Models\ProductCategory;

final readonly class EloquentProductCategoryCatalog implements ProductCategoryCatalog
{
    public function all(): array
    {
        $categories = [];

        foreach (ProductCategory::query()->orderBy('name')->orderBy('id')->get(['id', 'name']) as $category) {
            $categories[] = new ProductCategoryData($category->id, $category->name);
        }

        return $categories;
    }
}
