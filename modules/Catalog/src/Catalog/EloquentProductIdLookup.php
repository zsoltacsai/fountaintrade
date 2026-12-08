<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Catalog;

use FountainTrade\Catalog\Contracts\ProductIdLookup;
use FountainTrade\Catalog\Models\Product;

final readonly class EloquentProductIdLookup implements ProductIdLookup
{
    public function idsMatching(string $term = '', ?int $categoryId = null, int $limit = 5000): array
    {
        $query = Product::query()->withTrashed();
        $trimmed = trim($term);

        if ($trimmed !== '') {
            $query->matching($trimmed);
        }

        if ($categoryId !== null) {
            $query->where('category_id', $categoryId);
        }

        /** @var list<int> $ids */
        $ids = $query->orderBy('id')->limit(max(1, min($limit, 20000)))->pluck('id')->map(static fn (mixed $id): int => (int) $id)->values()->all();

        return $ids;
    }
}
