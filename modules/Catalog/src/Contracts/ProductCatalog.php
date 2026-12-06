<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Contracts;

interface ProductCatalog
{
    public function find(int|string $id): ?ProductData;

    public function findBySku(string $sku): ?ProductData;

    public function findByBarcode(string $barcode): ?ProductData;
}
