<?php

declare(strict_types=1);

namespace FountainTrade\Customers\Contracts;

interface CustomerDirectory
{
    public function find(int|string $id): ?CustomerData;

    /**
     * @return list<CustomerData>
     */
    public function search(string $term, int $limit = 20): array;
}
