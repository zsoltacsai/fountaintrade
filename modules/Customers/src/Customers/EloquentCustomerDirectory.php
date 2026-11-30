<?php

declare(strict_types=1);

namespace FountainTrade\Customers\Customers;

use FountainTrade\Customers\Contracts\CustomerData;
use FountainTrade\Customers\Contracts\CustomerDirectory;
use FountainTrade\Customers\Models\Customer;

final readonly class EloquentCustomerDirectory implements CustomerDirectory
{
    public function find(int|string $id): ?CustomerData
    {
        return Customer::query()->find($id)?->toData();
    }

    public function search(string $term, int $limit = 20): array
    {
        $term = trim($term);

        if ($term === '') {
            return [];
        }

        $limit = max(1, min($limit, 100));
        $pattern = '%'.$term.'%';

        /** @var list<CustomerData> $customers */
        $customers = Customer::query()
            ->where(static function ($query) use ($pattern): void {
                $query->where('name', 'like', $pattern)
                    ->orWhere('email', 'like', $pattern)
                    ->orWhere('phone', 'like', $pattern);
            })
            ->orderBy('name')
            ->orderBy('id')
            ->limit($limit)
            ->get()
            ->map(static fn (Customer $customer): CustomerData => $customer->toData())
            ->values()
            ->all();

        return $customers;
    }
}
