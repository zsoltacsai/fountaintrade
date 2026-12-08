<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Services;

use FountainTrade\Inventory\Contracts\StockLotData;
use FountainTrade\Inventory\Contracts\StockLots;
use FountainTrade\Inventory\Models\StockLot;

final readonly class EloquentStockLots implements StockLots
{
    public function forProduct(int|string $locationId, int|string $productId): array
    {
        return array_values(StockLot::query()
            ->where('location_id', $locationId)
            ->where('product_id', $productId)
            ->where('quantity', '>', 0)
            ->orderByRaw('expires_on is null')
            ->orderBy('expires_on')
            ->orderBy('id')
            ->get()
            ->map(static fn (StockLot $lot): StockLotData => $lot->toData())
            ->all());
    }

    public function expiring(string $onOrBefore, int|string|null $locationId = null, int $limit = 500): array
    {
        $query = StockLot::query()
            ->where('quantity', '>', 0)
            ->whereNotNull('expires_on')
            ->whereDate('expires_on', '<=', $onOrBefore);

        if ($locationId !== null) {
            $query->where('location_id', $locationId);
        }

        return array_values($query
            ->orderBy('expires_on')
            ->orderBy('id')
            ->limit($limit)
            ->get()
            ->map(static fn (StockLot $lot): StockLotData => $lot->toData())
            ->all());
    }
}
