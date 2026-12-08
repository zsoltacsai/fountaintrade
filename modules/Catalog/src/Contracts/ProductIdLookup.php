<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Contracts;

interface ProductIdLookup
{
    /**
     * @return list<int>
     */
    public function idsMatching(string $term = '', ?int $categoryId = null, int $limit = 5000): array;
}
