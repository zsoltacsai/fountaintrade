<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Catalog;

use FountainTrade\Catalog\Contracts\CatalogUnavailable;
use FountainTrade\Catalog\Contracts\ProductCategoryData;
use FountainTrade\Catalog\Contracts\ProductCategoryPaths;
use FountainTrade\Catalog\Models\Product;
use FountainTrade\Catalog\Models\ProductCategory;
use FountainTrade\Catalog\Services\ProductCategoryTree;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;

final readonly class EloquentProductCategoryPaths implements ProductCategoryPaths
{
    public function __construct(private Entitlements $entitlements, private TenantContext $tenantContext) {}

    public function forProduct(int|string $productId): ?array
    {
        return $this->forProducts([$productId])[(int) $productId] ?? null;
    }

    public function forProducts(array $productIds): array
    {
        if (! $this->entitlements->hasModule('catalog')) {
            throw CatalogUnavailable::notEntitled();
        }

        $tenantId = $this->tenantContext->currentTenantId();

        if ($tenantId === null || $tenantId === '') {
            throw MissingTenantContext::forModel(Product::class);
        }

        $tenantId = (int) $tenantId;
        $unique = array_values(array_unique(array_map(
            static fn (int|string $id): int => (int) $id,
            array_filter($productIds, static fn (int|string $id): bool => is_int($id) || ctype_digit($id)),
        )));

        $paths = [];
        $tree = null;

        foreach (array_chunk($unique, 500) as $chunk) {
            $products = Product::query()->where('tenant_id', $tenantId)->withoutTrashed()->whereIn('id', $chunk)->get(['id', 'category_id']);
            $categoryIds = array_values(array_unique(array_filter(
                $products->map(static fn (Product $product): ?int => $product->category_id)->all(),
                static fn (?int $id): bool => $id !== null,
            )));

            $categories = [];

            if ($categoryIds !== []) {
                $tree ??= ProductCategoryTree::forTenant($tenantId);

                foreach (ProductCategory::query()->where('tenant_id', $tenantId)->withoutTrashed()->whereIn('id', $categoryIds)->get(['id']) as $category) {
                    $categories[$category->id] = array_map(
                        static fn (int $id): ProductCategoryData => new ProductCategoryData($id, $tree->name($id) ?? ''),
                        $tree->chain($category->id),
                    );
                }
            }

            foreach ($products as $product) {
                $category = $product->category_id === null ? null : ($categories[$product->category_id] ?? null);
                $paths[$product->id] = $category ?? [];
            }
        }

        return $paths;
    }
}
