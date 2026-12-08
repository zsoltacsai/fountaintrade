<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Contracts;

final readonly class ProductCategoryData
{
    public function __construct(
        public int $id,
        public string $name,
    ) {}
}
