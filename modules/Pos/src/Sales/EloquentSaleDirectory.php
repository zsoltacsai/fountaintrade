<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Sales;

use FountainTrade\Pos\Contracts\SaleData;
use FountainTrade\Pos\Contracts\SaleDirectory;
use FountainTrade\Pos\Models\Sale;

final readonly class EloquentSaleDirectory implements SaleDirectory
{
    public function find(int|string $id): ?SaleData
    {
        return Sale::query()->with('lines')->find($id)?->toData();
    }

    public function recent(int $limit = 20): array
    {
        return array_values(Sale::query()
            ->with('lines')
            ->orderByDesc('completed_at')
            ->orderByDesc('id')
            ->limit(max(1, min($limit, 100)))
            ->get()
            ->map(static fn (Sale $sale): SaleData => $sale->toData())
            ->all());
    }
}
