<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Services;

use FountainTrade\Inventory\Contracts\StockLevelReader;
use FountainTrade\Inventory\Models\StockLevel;

final readonly class EloquentStockLevelReader implements StockLevelReader
{
    private const int CHUNK = 1000;

    public function levelsFor(array $productIds, ?array $locationIds = null): array
    {
        $levels = [];

        foreach (array_chunk(array_values(array_unique($productIds)), self::CHUNK) ?: [[]] as $chunk) {
            $query = StockLevel::query()->whereIn('product_id', $chunk);

            if ($locationIds !== null) {
                $query->whereIn('location_id', $locationIds);
            }

            foreach ($query->orderBy('product_id')->orderBy('location_id')->get() as $level) {
                $levels[] = $level->toData();
            }
        }

        return $levels;
    }
}
