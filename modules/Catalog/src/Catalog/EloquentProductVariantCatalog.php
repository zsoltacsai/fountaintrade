<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Catalog;

use FountainTrade\Catalog\Contracts\ProductVariantCatalog;
use FountainTrade\Catalog\Contracts\ProductVariantData;
use FountainTrade\Catalog\Models\ProductVariant;

final readonly class EloquentProductVariantCatalog implements ProductVariantCatalog
{
    public function find(int|string $id): ?ProductVariantData
    {
        return ProductVariant::query()->with('product')->find($id)?->toData();
    }

    public function findBySku(string $sku): ?ProductVariantData
    {
        return ProductVariant::query()->with('product')->where('sku', $sku)->first()?->toData();
    }

    public function forProduct(int|string $productId): array
    {
        /** @var list<ProductVariantData> $variants */
        $variants = ProductVariant::query()
            ->with('product')
            ->where('product_id', $productId)
            ->orderBy('id')
            ->get()
            ->map(static fn (ProductVariant $variant): ProductVariantData => $variant->toData())
            ->values()
            ->all();

        return $variants;
    }
}
