<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Services;

use FountainTrade\Catalog\Contracts\ProductCatalog;
use FountainTrade\Inventory\Contracts\InactiveLocation;
use FountainTrade\Inventory\Contracts\InsufficientLotStock;
use FountainTrade\Inventory\Contracts\InvalidStockLot;
use FountainTrade\Inventory\Contracts\InvalidStockMovement;
use FountainTrade\Inventory\Contracts\InvalidStockTake;
use FountainTrade\Inventory\Contracts\ProductNotInCatalog;
use FountainTrade\Inventory\Contracts\StockLedger;
use FountainTrade\Inventory\Contracts\StockMovementInput;
use FountainTrade\Inventory\Contracts\StockMovementReason;
use FountainTrade\Inventory\Contracts\StockTakeData;
use FountainTrade\Inventory\Contracts\StockTakeLineData;
use FountainTrade\Inventory\Contracts\StockTakes;
use FountainTrade\Inventory\Contracts\StockTakeStatus;
use FountainTrade\Inventory\Events\StockTakeStatusChanged;
use FountainTrade\Inventory\Models\Location;
use FountainTrade\Inventory\Models\StockLevel;
use FountainTrade\Inventory\Models\StockTake;
use FountainTrade\Inventory\Models\StockTakeLine;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;

final readonly class EloquentStockTakes implements StockTakes
{
    public function __construct(
        private StockLedger $ledger,
        private ProductCatalog $products,
    ) {}

    public function open(int|string $locationId, ?string $note = null, ?int $actorId = null): StockTakeData
    {
        $connection = DB::connection();

        return $connection->transaction(function () use ($connection, $locationId, $note, $actorId): StockTakeData {
            $location = Location::query()->whereKey($locationId)->lockForUpdate()->firstOrFail();

            if (! $location->active) {
                throw InactiveLocation::forMovement($location->id);
            }

            if (StockTake::query()->where('location_id', $location->id)->where('status', StockTakeStatus::Open)->exists()) {
                throw InvalidStockTake::alreadyOpen($location->id);
            }

            $take = StockTake::query()->create([
                'location_id' => $location->id,
                'status' => StockTakeStatus::Open,
                'note' => $note,
                'created_by' => $actorId,
            ]);

            $this->announce($connection, $take, 0, 0, $actorId);

            return $this->data($take->load('lines'));
        });
    }

    public function count(int|string $stockTakeId, int|string $productId, string $countedQuantity): StockTakeData
    {
        $counted = Quantity::toMillis($countedQuantity);

        if ($counted < 0) {
            throw InvalidStockTake::negativeCount($countedQuantity);
        }

        $product = $this->products->find($productId);

        if ($product === null) {
            throw ProductNotInCatalog::forProduct($productId);
        }

        return DB::connection()->transaction(function () use ($stockTakeId, $productId, $counted, $product): StockTakeData {
            $take = StockTake::query()->whereKey($stockTakeId)->lockForUpdate()->firstOrFail();

            if ($take->status !== StockTakeStatus::Open) {
                throw InvalidStockTake::notOpen($take->id);
            }

            $expected = StockLevel::query()
                ->where('location_id', $take->location_id)
                ->where('product_id', $productId)
                ->value('quantity');

            if ($product->archived && $counted > Quantity::toMillis((string) ($expected ?? '0'))) {
                throw InvalidStockTake::archivedIncrease($productId);
            }

            $values = [
                'expected_quantity' => Quantity::fromMillis(Quantity::toMillis((string) ($expected ?? '0'))),
                'counted_quantity' => Quantity::fromMillis($counted),
            ];

            $line = StockTakeLine::query()->where('stock_take_id', $take->id)->where('product_id', $productId)->first();

            if ($line === null) {
                StockTakeLine::query()->create(['stock_take_id' => $take->id, 'product_id' => $productId, ...$values]);
            } else {
                $line->update($values);
            }

            return $this->data($take->load('lines'));
        });
    }

    public function complete(int|string $stockTakeId, ?int $actorId = null): StockTakeData
    {
        $connection = DB::connection();

        return $connection->transaction(function () use ($connection, $stockTakeId, $actorId): StockTakeData {
            $take = StockTake::query()->whereKey($stockTakeId)->lockForUpdate()->firstOrFail();

            if ($take->status !== StockTakeStatus::Open) {
                throw InvalidStockTake::notOpen($take->id);
            }

            $lines = $take->lines()->get();

            if ($lines->isEmpty()) {
                throw InvalidStockTake::emptyCount($take->id);
            }

            $adjusted = 0;

            foreach ($lines as $line) {
                $variance = Quantity::toMillis($line->counted_quantity) - Quantity::toMillis($line->expected_quantity);
                $line->applied_variance = Quantity::fromMillis($variance);

                if ($variance !== 0) {
                    try {
                        $movement = $this->ledger->record(new StockMovementInput(
                            locationId: $take->location_id,
                            productId: $line->product_id,
                            quantity: Quantity::fromMillis($variance),
                            reason: StockMovementReason::Adjustment,
                            note: 'Stocktake #'.$take->id,
                            actorId: $actorId,
                        ));
                    } catch (ProductNotInCatalog|InvalidStockMovement|InvalidStockLot|InsufficientLotStock) {
                        throw InvalidStockTake::lineRejected($take->id, $line->product_id);
                    }
                    $line->movement_id = $movement->id;
                    $adjusted++;
                }

                $line->save();
            }

            $take->status = StockTakeStatus::Completed;
            $take->closed_by = $actorId;
            $take->closed_at = now();
            $take->save();

            $this->announce($connection, $take, $lines->count(), $adjusted, $actorId);

            return $this->data($take->load('lines'));
        });
    }

    public function removeLine(int|string $stockTakeId, int|string $productId): StockTakeData
    {
        return DB::connection()->transaction(function () use ($stockTakeId, $productId): StockTakeData {
            $take = StockTake::query()->whereKey($stockTakeId)->lockForUpdate()->firstOrFail();

            if ($take->status !== StockTakeStatus::Open) {
                throw InvalidStockTake::notOpen($take->id);
            }

            if (StockTakeLine::query()->where('stock_take_id', $take->id)->where('product_id', $productId)->delete() === 0) {
                throw InvalidStockTake::lineNotFound($take->id, $productId);
            }

            return $this->data($take->load('lines'));
        });
    }

    public function cancel(int|string $stockTakeId, ?int $actorId = null): StockTakeData
    {
        $connection = DB::connection();

        return $connection->transaction(function () use ($connection, $stockTakeId, $actorId): StockTakeData {
            $take = StockTake::query()->whereKey($stockTakeId)->lockForUpdate()->firstOrFail();

            if ($take->status !== StockTakeStatus::Open) {
                throw InvalidStockTake::notOpen($take->id);
            }

            $take->status = StockTakeStatus::Cancelled;
            $take->closed_by = $actorId;
            $take->closed_at = now();
            $take->save();

            $this->announce($connection, $take, $take->lines()->count(), 0, $actorId);

            return $this->data($take->load('lines'));
        });
    }

    public function find(int|string $stockTakeId): ?StockTakeData
    {
        $take = StockTake::query()->with('lines')->find($stockTakeId);

        return $take === null ? null : $this->data($take);
    }

    public function recent(int $limit = 20): array
    {
        return array_values(StockTake::query()
            ->with('lines')
            ->orderByDesc('id')
            ->limit(max(1, min($limit, 100)))
            ->get()
            ->map(fn (StockTake $take): StockTakeData => $this->data($take))
            ->all());
    }

    private function announce(Connection $connection, StockTake $take, int $lineCount, int $adjusted, ?int $actorId): void
    {
        $event = new StockTakeStatusChanged(
            tenantId: $take->tenant_id,
            stockTakeId: $take->id,
            locationId: $take->location_id,
            status: $take->status,
            lineCount: $lineCount,
            adjustedCount: $adjusted,
            actorId: $actorId,
            occurredAt: now()->toImmutable(),
        );

        $connection->afterCommit(static fn () => event($event));
    }

    private function data(StockTake $take): StockTakeData
    {
        return new StockTakeData(
            id: $take->id,
            tenantId: $take->tenant_id,
            locationId: $take->location_id,
            status: $take->status,
            note: $take->note,
            createdBy: $take->created_by,
            openedAt: ($take->created_at ?? now())->toImmutable(),
            closedAt: $take->closed_at?->toImmutable(),
            lines: array_values($take->lines->map(static fn (StockTakeLine $line): StockTakeLineData => new StockTakeLineData(
                productId: $line->product_id,
                expectedQuantity: $line->expected_quantity,
                countedQuantity: $line->counted_quantity,
                variance: Quantity::fromMillis(Quantity::toMillis($line->counted_quantity) - Quantity::toMillis($line->expected_quantity)),
                appliedVariance: $line->applied_variance,
                movementId: $line->movement_id,
            ))->all()),
        );
    }
}
