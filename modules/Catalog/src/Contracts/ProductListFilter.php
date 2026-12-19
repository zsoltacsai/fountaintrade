<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Contracts;

final readonly class ProductListFilter
{
    /**
     * @param  list<int>  $categoryIds
     */
    public function __construct(
        public ?string $term = null,
        public array $categoryIds = [],
        public bool $activeOnly = true,
    ) {}
}
