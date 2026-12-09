<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Counting;

use FountainTrade\Inventory\Contracts\InvalidStockMovement;
use FountainTrade\Inventory\Contracts\InvalidStockTake;
use FountainTrade\Inventory\Contracts\ProductNotInCatalog;
use FountainTrade\Inventory\Contracts\StockTakeData;
use FountainTrade\Inventory\Contracts\StockTakes;
use FountainTrade\Inventory\Contracts\StockTakeStatus;
use FountainTrade\Pos\Models\Device;

final readonly class MobileCount
{
    public const string FLAG = 'pos.mobile-count';

    private const int LOOKBACK = 100;

    public function __construct(private StockTakes $stockTakes) {}

    public function openFor(Device $device): ?StockTakeData
    {
        foreach ($this->stockTakes->recent(self::LOOKBACK) as $stockTake) {
            if ($stockTake->status === StockTakeStatus::Open && $stockTake->locationId === $device->location_id) {
                return $stockTake;
            }
        }

        return null;
    }

    /**
     * @param  list<array{product_id: int, quantity: string}>  $counts
     * @return array{status: string, results: list<array{product_id: int, status: string}>}
     */
    public function submit(Device $device, int $stockTakeId, array $counts): array
    {
        $stockTake = $this->stockTakes->find($stockTakeId);

        if ($stockTake === null || $stockTake->locationId !== $device->location_id) {
            return ['status' => 'unknown_stock_take', 'results' => []];
        }

        if ($stockTake->status !== StockTakeStatus::Open) {
            return ['status' => 'not_open', 'results' => []];
        }

        $results = [];

        foreach ($counts as $count) {
            $results[] = ['product_id' => $count['product_id'], 'status' => $this->record($stockTakeId, $count)];
        }

        return ['status' => 'ok', 'results' => $results];
    }

    /**
     * @param  array{product_id: int, quantity: string}  $count
     */
    private function record(int $stockTakeId, array $count): string
    {
        try {
            $this->stockTakes->count($stockTakeId, $count['product_id'], $count['quantity']);
        } catch (ProductNotInCatalog) {
            return 'unknown_product';
        } catch (InvalidStockTake) {
            return 'not_open';
        } catch (InvalidStockMovement) {
            return 'invalid_quantity';
        }

        return 'counted';
    }
}
