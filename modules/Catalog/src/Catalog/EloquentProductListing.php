<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Catalog;

use FountainTrade\Catalog\Contracts\CatalogUnavailable;
use FountainTrade\Catalog\Contracts\ProductListFilter;
use FountainTrade\Catalog\Contracts\ProductListing;
use FountainTrade\Catalog\Models\Product;
use FountainTrade\Catalog\Services\ProductPricing;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use Illuminate\Database\Eloquent\Builder;

final readonly class EloquentProductListing implements ProductListing
{
    public const int MAX_LIMIT = 200;

    public function __construct(private ProductPricing $pricing, private Entitlements $entitlements) {}

    public function listing(ProductListFilter $filter, ?int $afterId = null, int $limit = 50): array
    {
        $query = $this->query($filter);

        if ($afterId !== null) {
            $query->where('id', '>', $afterId);
        }

        return array_values($query
            ->with('barcodes')
            ->orderBy('id')
            ->limit(max(1, min($limit, self::MAX_LIMIT)))
            ->get()
            ->map(fn (Product $product) => $product->toData($this->pricing->rate($product->vat_rate_code)))
            ->all());
    }

    public function countMatching(ProductListFilter $filter): int
    {
        return $this->query($filter)->count();
    }

    /**
     * @return Builder<Product>
     */
    private function query(ProductListFilter $filter): Builder
    {
        if (! $this->entitlements->hasModule('catalog')) {
            throw CatalogUnavailable::notEntitled();
        }

        $query = Product::query();

        if ($filter->activeOnly) {
            $query->where('active', true);
        }

        $term = trim((string) $filter->term);

        if ($term !== '') {
            $query->matching($term);
        }

        if ($filter->categoryIds !== []) {
            $query->whereIn('category_id', $filter->categoryIds);
        }

        return $query;
    }
}
