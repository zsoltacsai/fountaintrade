<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Services;

use FountainTrade\Catalog\Contracts\ProductCatalog;
use FountainTrade\Inventory\Contracts\InactiveLocation;
use FountainTrade\Inventory\Contracts\InvalidStockMovement;
use FountainTrade\Inventory\Contracts\LowStockItem;
use FountainTrade\Inventory\Contracts\LowStockMonitor;
use FountainTrade\Inventory\Contracts\LowStockSummary;
use FountainTrade\Inventory\Contracts\ProductNotInCatalog;
use FountainTrade\Inventory\Events\StockThresholdChanged;
use FountainTrade\Inventory\Models\Location;
use FountainTrade\Inventory\Models\StockMovement;
use FountainTrade\Inventory\Models\StockThreshold;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

final readonly class EloquentLowStockMonitor implements LowStockMonitor
{
    private const int FORECAST_DAYS = 30;

    public function __construct(private ProductCatalog $products) {}

    public function threshold(int|string $locationId, int|string $productId): ?string
    {
        return StockThreshold::query()
            ->where('location_id', $locationId)
            ->where('product_id', $productId)
            ->value('min_quantity');
    }

    public function setThreshold(int|string $locationId, int|string $productId, ?string $minQuantity, ?int $actorId = null): void
    {
        $minMillis = $minQuantity === null ? null : Quantity::toMillis($minQuantity);

        if ($minMillis !== null && $minMillis < 0) {
            throw InvalidStockMovement::malformedQuantity((string) $minQuantity);
        }

        if ($this->products->find($productId) === null) {
            throw ProductNotInCatalog::forProduct($productId);
        }

        $connection = DB::connection();

        $connection->transaction(function () use ($connection, $locationId, $productId, $minMillis, $actorId): void {
            $location = Location::query()->whereKey($locationId)->lockForUpdate()->firstOrFail();

            if (! $location->active) {
                throw InactiveLocation::forMovement($location->id);
            }

            $existing = StockThreshold::query()
                ->where('location_id', $location->id)
                ->where('product_id', $productId)
                ->lockForUpdate()
                ->first();

            $before = $existing?->min_quantity;
            $after = $minMillis === null ? null : Quantity::fromMillis($minMillis);

            if ($before === $after) {
                return;
            }

            if ($after === null) {
                $existing?->delete();
                $thresholdId = (int) $existing?->id;
            } elseif ($existing === null) {
                $thresholdId = StockThreshold::query()->create([
                    'location_id' => $location->id,
                    'product_id' => $productId,
                    'min_quantity' => $after,
                ])->id;
            } else {
                $existing->min_quantity = $after;
                $existing->save();
                $thresholdId = $existing->id;
            }

            $event = new StockThresholdChanged(
                tenantId: $location->tenant_id,
                locationId: $location->id,
                productId: (int) $productId,
                thresholdId: $thresholdId,
                minQuantityBefore: $before,
                minQuantityAfter: $after,
                actorId: $actorId,
                occurredAt: now()->toImmutable(),
            );

            $connection->afterCommit(static fn () => event($event));
        });
    }

    public function lowStock(int|string|null $locationId = null): array
    {
        $query = $this->lowStockQuery()
            ->orderBy('inventory_stock_thresholds.location_id')
            ->orderBy('inventory_stock_thresholds.product_id');

        if ($locationId !== null) {
            $query->where('inventory_stock_thresholds.location_id', $locationId);
        }

        return $this->items($query->get());
    }

    public function mostUrgent(int $limit): LowStockSummary
    {
        $total = $this->lowStockQuery()->toBase()->count();

        if ($total === 0 || $limit < 1) {
            return new LowStockSummary($total, []);
        }

        $rows = $this->lowStockQuery()
            ->orderByRaw('CASE WHEN inventory_stock_thresholds.min_quantity > 0 THEN (COALESCE(levels.quantity, 0) * 1.0) / inventory_stock_thresholds.min_quantity ELSE COALESCE(levels.quantity, 0) END')
            ->orderBy('inventory_stock_thresholds.location_id')
            ->orderBy('inventory_stock_thresholds.product_id')
            ->limit($limit)
            ->get();

        return new LowStockSummary($total, $this->items($rows));
    }

    /**
     * @return Builder<StockThreshold>
     */
    private function lowStockQuery(): Builder
    {
        return StockThreshold::query()
            ->leftJoin('inventory_stock_levels as levels', static function ($join): void {
                $join->on('levels.tenant_id', '=', 'inventory_stock_thresholds.tenant_id')
                    ->on('levels.location_id', '=', 'inventory_stock_thresholds.location_id')
                    ->on('levels.product_id', '=', 'inventory_stock_thresholds.product_id');
            })
            ->whereRaw('COALESCE(levels.quantity, 0) <= inventory_stock_thresholds.min_quantity')
            ->select('inventory_stock_thresholds.location_id', 'inventory_stock_thresholds.product_id', 'inventory_stock_thresholds.min_quantity')
            ->selectRaw('COALESCE(levels.quantity, 0) as current_quantity');
    }

    /**
     * @param  Collection<int, StockThreshold>  $rows
     * @return list<LowStockItem>
     */
    private function items(Collection $rows): array
    {
        if ($rows->isEmpty()) {
            return [];
        }

        $outflow = $this->outflow(array_values(array_map(intval(...), $rows->pluck('location_id')->unique()->all())), array_values(array_map(intval(...), $rows->pluck('product_id')->unique()->all())));
        $items = [];

        foreach ($rows as $row) {
            $current = Quantity::toMillis((string) $row->getAttribute('current_quantity'));
            $minimum = Quantity::toMillis((string) $row->min_quantity);
            $window = $outflow[$row->location_id.':'.$row->product_id] ?? 0;
            $daily = intdiv($window, self::FORECAST_DAYS);

            $items[] = new LowStockItem(
                locationId: $row->location_id,
                productId: $row->product_id,
                quantity: Quantity::fromMillis($current),
                minQuantity: Quantity::fromMillis($minimum),
                shortage: Quantity::fromMillis(max(0, $minimum - $current)),
                averageDailyOutflow: $window === 0 ? null : Quantity::fromMillis($daily),
                daysOfCover: $window === 0 ? null : round($current / ($window / self::FORECAST_DAYS), 1),
            );
        }

        return $items;
    }

    /**
     * @param  list<int>  $locationIds
     * @param  list<int>  $productIds
     * @return array<string, int>
     */
    private function outflow(array $locationIds, array $productIds): array
    {
        $totals = [];

        $rows = StockMovement::query()
            ->whereIn('location_id', $locationIds)
            ->whereIn('product_id', $productIds)
            ->where('reason', 'issue')
            ->where('created_at', '>=', now()->subDays(self::FORECAST_DAYS))
            ->selectRaw('location_id, product_id, SUM(-quantity) as total')
            ->groupBy('location_id', 'product_id')
            ->get();

        foreach ($rows as $row) {
            $totals[$row->location_id.':'.$row->product_id] = (int) round(((float) $row->getAttribute('total')) * 1000);
        }

        return $totals;
    }
}
