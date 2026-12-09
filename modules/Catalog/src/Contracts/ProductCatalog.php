<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Contracts;

use Carbon\CarbonImmutable;

interface ProductCatalog
{
    public function find(int|string $id): ?ProductData;

    public function findBySku(string $sku): ?ProductData;

    public function findByBarcode(string $barcode): ?ProductData;

    /**
     * @param  list<int|string>  $ids
     * @return array<int, ProductData>
     */
    public function findMany(array $ids): array;

    /**
     * @return list<ProductData>
     */
    public function search(string $term, int $limit = 20): array;

    /**
     * @return list<ProductData>
     */
    public function changedSince(?CarbonImmutable $since, ?int $afterId = null, int $limit = 500): array;
}
