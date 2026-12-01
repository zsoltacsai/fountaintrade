<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Purchasing;

use FountainTrade\Purchasing\Contracts\SupplierData;
use FountainTrade\Purchasing\Contracts\SupplierDirectory;
use FountainTrade\Purchasing\Models\Supplier;

final readonly class EloquentSupplierDirectory implements SupplierDirectory
{
    public function all(): array
    {
        return array_values(Supplier::query()
            ->orderBy('name')
            ->orderBy('id')
            ->get()
            ->map(static fn (Supplier $supplier): SupplierData => $supplier->toData())
            ->all());
    }

    public function find(int|string $id): ?SupplierData
    {
        return Supplier::query()->find($id)?->toData();
    }
}
