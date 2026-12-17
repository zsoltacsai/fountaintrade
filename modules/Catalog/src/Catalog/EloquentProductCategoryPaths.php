<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Catalog;

use FountainTrade\Catalog\Contracts\CatalogUnavailable;
use FountainTrade\Catalog\Contracts\ProductCategoryData;
use FountainTrade\Catalog\Contracts\ProductCategoryPaths;
use FountainTrade\Catalog\Models\Product;
use FountainTrade\Catalog\Models\ProductCategory;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;

final readonly class EloquentProductCategoryPaths implements ProductCategoryPaths
{
    public function __construct(private Entitlements $entitlements) {}

    public function forProduct(int|string $productId): ?array
    {
        return $this->forProducts([$productId])[(int) $productId] ?? null;
    }

    public function forProducts(array $productIds): array
    {
        if (! $this->entitlements->hasModule('catalog')) {
            throw CatalogUnavailable::notEntitled();
        }

        $unique = array_values(array_unique(array_map(
            static fn (int|string $id): int => (int) $id,
            array_filter($productIds, static fn (int|string $id): bool => is_int($id) || ctype_digit($id)),
        )));

        $paths = [];

        foreach (array_chunk($unique, 500) as $chunk) {
            $products = Product::query()->whereIn('id', $chunk)->get(['id', 'category_id']);
            $categoryIds = array_values(array_unique(array_filter(
                $products->map(static fn (Product $product): ?int => $product->category_id)->all(),
                static fn (?int $id): bool => $id !== null,
            )));

            $categories = [];

            if ($categoryIds !== []) {
                foreach (ProductCategory::query()->whereIn('id', $categoryIds)->get(['id', 'name']) as $category) {
                    $categories[$category->id] = new ProductCategoryData($category->id, $category->name);
                }
            }

            foreach ($products as $product) {
                $category = $product->category_id === null ? null : ($categories[$product->category_id] ?? null);
                $paths[$product->id] = $category === null ? [] : [$category];
            }
        }

        return $paths;
    }
}
