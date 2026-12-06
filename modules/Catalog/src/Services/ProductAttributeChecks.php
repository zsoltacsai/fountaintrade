<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Services;

use FountainTrade\Catalog\Models\Product;
use FountainTrade\Catalog\Models\ProductBarcode;

final readonly class ProductAttributeChecks
{
    public function __construct(private ProductPricing $pricing) {}

    /**
     * @param  array<string, mixed>  $attributes
     * @return list<ProductIssue>
     */
    public function check(array $attributes, ?Product $existing): array
    {
        return [...$this->barcodeIssues($attributes, $existing), ...$this->pricing->resolve($attributes, $existing)->issues];
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return list<ProductIssue>
     */
    private function barcodeIssues(array $attributes, ?Product $existing): array
    {
        $issues = [];
        $keys = [];

        foreach ($this->rawBarcodes($attributes) as $field => $values) {
            foreach ($values as $raw) {
                $canonical = BarcodeNormalizer::canonical($raw);

                if ($canonical === null) {
                    $issues[] = new ProductIssue('invalid_barcode', $field);

                    continue;
                }

                if (BarcodeNormalizer::checksumValid($canonical) === false) {
                    $issues[] = new ProductIssue('barcode_checksum', $field, true);
                }

                $keys[$field][] = BarcodeNormalizer::key($canonical);
            }
        }

        $all = array_values(array_unique([...($keys['barcode'] ?? []), ...($keys['secondary_barcodes'] ?? [])]));

        if ($all === []) {
            return $issues;
        }

        $query = ProductBarcode::query()->whereIn('barcode_key', $all);

        if ($existing !== null) {
            $query->where('product_id', '!=', $existing->id);
        }

        $taken = $query->pluck('barcode_key')->all();

        foreach (['barcode', 'secondary_barcodes'] as $field) {
            if (array_intersect($keys[$field] ?? [], $taken) !== []) {
                $issues[] = new ProductIssue('duplicate_barcode', $field);
            }
        }

        return $issues;
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, list<string>>
     */
    private function rawBarcodes(array $attributes): array
    {
        $raw = [];

        if (is_string($attributes['barcode'] ?? null) && $attributes['barcode'] !== '') {
            $raw['barcode'] = [$attributes['barcode']];
        }

        if (is_array($attributes['secondary_barcodes'] ?? null)) {
            $raw['secondary_barcodes'] = array_values(array_filter($attributes['secondary_barcodes'], is_string(...)));
        }

        return $raw;
    }
}
