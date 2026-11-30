<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Contracts;

final readonly class ProductData
{
    public function __construct(
        public int $id,
        public int $tenantId,
        public string $sku,
        public string $name,
        public ProductType $type,
        public ?string $description,
        public bool $active,
        public ?int $categoryId = null,
    ) {}
}
