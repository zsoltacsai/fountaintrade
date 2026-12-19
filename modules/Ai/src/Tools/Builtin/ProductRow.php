<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Tools\Builtin;

use FountainTrade\Catalog\Contracts\ProductData;

final class ProductRow
{
    public const array SUMMARY_FIELDS = [
        'product_id',
        'sku',
        'name',
        'barcode',
        'active',
        'archived',
        'unit',
        'sale_price_net_minor',
        'sale_price_gross_minor',
        'currency',
        'vat_rate_basis_points',
    ];

    public const array TEXT_FIELDS = [
        'sku' => 64,
        'name' => 200,
        'barcode' => 64,
        'unit' => 32,
    ];

    /**
     * @return array<string, scalar|null>
     */
    public static function summary(ProductData $product): array
    {
        $price = $product->salePriceGross ?? $product->salePriceNet;

        return [
            'product_id' => $product->id,
            'sku' => $product->sku,
            'name' => $product->name,
            'barcode' => $product->primaryBarcode,
            'active' => $product->active,
            'archived' => $product->archived,
            'unit' => $product->unit,
            'sale_price_net_minor' => $product->salePriceNet?->amount,
            'sale_price_gross_minor' => $product->salePriceGross?->amount,
            'currency' => $price?->currency->code,
            'vat_rate_basis_points' => $product->vatRateBasisPoints,
        ];
    }
}
