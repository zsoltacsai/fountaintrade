<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Services;

final readonly class ProductIssue
{
    public function __construct(
        public string $code,
        public string $field,
        public bool $warning = false,
    ) {}

    public function message(): string
    {
        return match ($this->code) {
            'invalid_barcode' => __('catalog::products.issues.invalid_barcode'),
            'duplicate_barcode' => __('catalog::products.issues.duplicate_barcode'),
            'barcode_checksum' => __('catalog::products.issues.barcode_checksum'),
            'negative_price' => __('catalog::products.issues.negative_price'),
            'invalid_price' => __('catalog::products.issues.invalid_price'),
            'unknown_vat_rate' => __('catalog::products.issues.unknown_vat_rate'),
            default => __('catalog::products.issues.price_vat_mismatch'),
        };
    }
}
