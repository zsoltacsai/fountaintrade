<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Contracts;

final readonly class ProductVariantData
{
    public function __construct(
        public int $id,
        public int $tenantId,
        public int $productId,
        public string $sku,
        public string $name,
        public ?string $size,
        public ?string $color,
        public bool $active,
    ) {}
}
