<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Catalog;

use FountainTrade\Catalog\Contracts\ProductCatalog;
use FountainTrade\Catalog\Contracts\ProductData;
use FountainTrade\Catalog\Models\Product;
use FountainTrade\Catalog\Models\ProductBarcode;
use FountainTrade\Catalog\Services\BarcodeNormalizer;
use FountainTrade\Catalog\Services\ProductPricing;

final readonly class EloquentProductCatalog implements ProductCatalog
{
    public function __construct(private ProductPricing $pricing) {}

    public function find(int|string $id): ?ProductData
    {
        return $this->data(Product::query()->with('barcodes')->find($id));
    }

    public function findBySku(string $sku): ?ProductData
    {
        return $this->data(Product::query()->with('barcodes')->where('sku', $sku)->first());
    }

    public function findByBarcode(string $barcode): ?ProductData
    {
        $canonical = BarcodeNormalizer::canonical($barcode);

        if ($canonical === null) {
            return null;
        }

        $productId = ProductBarcode::query()->where('barcode_key', BarcodeNormalizer::key($canonical))->value('product_id');

        return $productId === null ? null : $this->find($productId);
    }

    private function data(?Product $product): ?ProductData
    {
        return $product?->toData($this->pricing->rate($product->vat_rate_code));
    }
}
