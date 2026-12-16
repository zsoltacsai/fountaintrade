<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Services;

use Carbon\CarbonImmutable;
use FountainTrade\Catalog\Contracts\ProductCatalog;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Inventory\Contracts\InactiveLocation;
use FountainTrade\Inventory\Contracts\InsufficientStock;
use FountainTrade\Inventory\Contracts\InvalidStockMovement;
use FountainTrade\Inventory\Contracts\NegativeProductionStockPolicy;
use FountainTrade\Inventory\Contracts\ProductNotInCatalog;
use FountainTrade\Inventory\Contracts\StockLedger;
use FountainTrade\Inventory\Contracts\StockLevelData;
use FountainTrade\Inventory\Contracts\StockMovementData;
use FountainTrade\Inventory\Contracts\StockMovementInput;
use FountainTrade\Inventory\Contracts\StockMovementReason;
use FountainTrade\Inventory\Contracts\StockQuantityOverflow;
use FountainTrade\Inventory\Events\LowStockReached;
use FountainTrade\Inventory\Events\StockChanged;
use FountainTrade\Inventory\Models\Location;
use FountainTrade\Inventory\Models\StockLevel;
use FountainTrade\Inventory\Models\StockMovement;
use FountainTrade\Inventory\Models\StockThreshold;
use Illuminate\Support\Facades\DB;

final readonly class EloquentStockLedger implements StockLedger
{
    private const int TRANSACTION_ATTEMPTS = 3;

    public function __construct(private ProductCatalog $products, private StockLotAllocator $lots, private NegativeProductionStockPolicy $negativeProduction) {}

    public function level(int|string $locationId, int|string $productId): ?StockLevelData
    {
        return StockLevel::query()
            ->where('location_id', $locationId)
            ->where('product_id', $productId)
            ->first()
            ?->toData();
    }

    public function levelsAt(int|string $locationId): array
    {
        return array_values(StockLevel::query()
            ->where('location_id', $locationId)
            ->orderBy('product_id')
            ->get()
            ->map(static fn (StockLevel $level): StockLevelData => $level->toData())
            ->all());
    }

    public function history(int|string $locationId, int|string $productId, int $limit = 20): array
    {
        return array_values(StockMovement::query()
            ->where('location_id', $locationId)
            ->where('product_id', $productId)
            ->with('allocations.lot')
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->map(static fn (StockMovement $movement): StockMovementData => $movement->toData())
            ->all());
    }

    public function record(StockMovementInput $movement): StockMovementData
    {
        $delta = Quantity::toMillis($movement->quantity);
        $this->assertReasonMatchesQuantity($movement->reason, $delta, $movement->quantity);
        $this->assertProductionKeepsStockNonNegative($movement);
        $this->assertNegativeProductionAllowed($movement);
        $sourceType = $this->normalizedSourceType($movement->sourceType, $movement->sourceId);

        $product = $this->products->find($movement->productId);

        if ($product === null || ($product->archived && $delta > 0)) {
            throw ProductNotInCatalog::forProduct($movement->productId);
        }

        $tenantId = $this->tenantId();
        $connection = DB::connection();

        return $connection->transaction(function () use ($movement, $delta, $tenantId, $sourceType): StockMovementData {
            $location = Location::query()
                ->whereKey($movement->locationId)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $location->active) {
                throw InactiveLocation::forMovement($location->id);
            }

            $recordedAt = now();

            DB::table('inventory_stock_levels')->upsert(
                [[
                    'tenant_id' => $tenantId,
                    'location_id' => $location->id,
                    'product_id' => $movement->productId,
                    'quantity' => Quantity::fromMillis(0),
                    'created_at' => $recordedAt,
                    'updated_at' => $recordedAt,
                ]],
                ['tenant_id', 'location_id', 'product_id'],
                ['updated_at'],
            );

            $level = StockLevel::query()
                ->where('location_id', $location->id)
                ->where('product_id', $movement->productId)
                ->lockForUpdate()
                ->firstOrFail();

            $before = Quantity::toMillis($level->quantity);
            $after = $before + $delta;

            $mayGoNegative = $movement->allowNegative || $movement->allowNegativeProduction;

            if ($after < 0 && ! $mayGoNegative) {
                throw InsufficientStock::forLevel(
                    locationId: $location->id,
                    productId: $movement->productId,
                    available: Quantity::fromMillis($before),
                    requested: $movement->quantity,
                );
            }

            if ($after > Quantity::maxMillis()) {
                throw StockQuantityOverflow::forLevel(
                    locationId: $location->id,
                    productId: $movement->productId,
                    available: Quantity::fromMillis($before),
                    requested: $movement->quantity,
                );
            }

            $level->quantity = Quantity::fromMillis($after);
            $level->save();

            $entry = StockMovement::query()->create([
                'location_id' => $location->id,
                'product_id' => $movement->productId,
                'quantity' => Quantity::fromMillis($delta),
                'reason' => $movement->reason,
                'note' => $movement->note,
                'actor_id' => $movement->actorId,
                'source_type' => $sourceType,
                'source_id' => $movement->sourceId,
                'resulted_negative' => $after < 0,
            ]);

            $allocations = $this->lots->apply($entry, $before, $delta, $movement->reason, $movement->lots, $mayGoNegative);
            $occurredAt = ($entry->created_at ?? $recordedAt)->toImmutable();
            $minimum = StockThreshold::query()
                ->where('location_id', $location->id)
                ->where('product_id', $movement->productId)
                ->value('min_quantity');
            $lowStockMinimum = is_string($minimum) && $before > Quantity::toMillis($minimum) && $after <= Quantity::toMillis($minimum)
                ? $minimum
                : null;

            $this->dispatchAfterCommit(
                tenantId: $tenantId,
                locationId: $location->id,
                productId: $movement->productId,
                movementId: $entry->id,
                before: $before,
                after: $after,
                delta: $delta,
                reason: $movement->reason,
                actorId: $movement->actorId,
                occurredAt: $occurredAt,
                importRunId: $movement->importRunId,
                lowStockMinimum: $lowStockMinimum,
            );

            return $entry->toData($allocations);
        }, self::TRANSACTION_ATTEMPTS);
    }

    private function normalizedSourceType(?string $sourceType, ?int $sourceId): ?string
    {
        $type = $sourceType === null ? null : trim($sourceType);

        if ($type === null && $sourceId === null) {
            return null;
        }

        if ($type === null || $sourceId === null || $sourceId < 1 || mb_strlen($type) > 64 || preg_match('/^[a-z0-9_.]+$/', $type) !== 1) {
            throw InvalidStockMovement::badSourceReference();
        }

        return $type;
    }

    private function assertProductionKeepsStockNonNegative(StockMovementInput $movement): void
    {
        if ($movement->allowNegative && in_array($movement->reason, [
            StockMovementReason::ProductionConsumption,
            StockMovementReason::ProductionOutput,
            StockMovementReason::ProductionReversal,
            StockMovementReason::ChannelSale,
            StockMovementReason::ChannelReturn,
        ], true)) {
            throw InvalidStockMovement::negativeStockNotAllowed($movement->reason);
        }
    }

    private function assertNegativeProductionAllowed(StockMovementInput $movement): void
    {
        if (! $movement->allowNegativeProduction) {
            return;
        }

        $reasonAllowed = in_array($movement->reason, [
            StockMovementReason::ProductionConsumption,
            StockMovementReason::ProductionReversal,
        ], true);

        if (! $reasonAllowed || ! $this->negativeProduction->allowed()) {
            throw InvalidStockMovement::negativeStockNotAllowed($movement->reason);
        }
    }

    private function assertReasonMatchesQuantity(StockMovementReason $reason, int $delta, string $quantity): void
    {
        if ($delta === 0) {
            throw InvalidStockMovement::zeroQuantity();
        }

        if (in_array($reason, [StockMovementReason::Receipt, StockMovementReason::TransferIn, StockMovementReason::ProductionOutput, StockMovementReason::ChannelReturn], true) && $delta < 0) {
            throw InvalidStockMovement::wrongDirection($reason, $quantity);
        }

        if (in_array($reason, [StockMovementReason::Issue, StockMovementReason::TransferOut, StockMovementReason::ProductionConsumption, StockMovementReason::ChannelSale], true) && $delta > 0) {
            throw InvalidStockMovement::wrongDirection($reason, $quantity);
        }
    }

    private function dispatchAfterCommit(
        int $tenantId,
        int $locationId,
        int $productId,
        int $movementId,
        int $before,
        int $after,
        int $delta,
        StockMovementReason $reason,
        ?int $actorId,
        CarbonImmutable $occurredAt,
        ?int $importRunId,
        ?string $lowStockMinimum = null,
    ): void {
        DB::connection()->afterCommit(static function () use (
            $tenantId,
            $locationId,
            $productId,
            $movementId,
            $before,
            $after,
            $delta,
            $reason,
            $actorId,
            $occurredAt,
            $importRunId,
            $lowStockMinimum,
        ): void {
            event(new StockChanged(
                tenantId: $tenantId,
                locationId: $locationId,
                productId: $productId,
                movementId: $movementId,
                quantityBefore: Quantity::fromMillis($before),
                quantityAfter: Quantity::fromMillis($after),
                quantityDelta: Quantity::fromMillis($delta),
                reason: $reason,
                actorId: $actorId,
                occurredAt: $occurredAt,
                importRunId: $importRunId,
            ));

            if ($lowStockMinimum !== null) {
                event(new LowStockReached(
                    tenantId: $tenantId,
                    locationId: $locationId,
                    productId: $productId,
                    quantity: Quantity::fromMillis($after),
                    minQuantity: $lowStockMinimum,
                    occurredAt: $occurredAt,
                ));
            }
        });
    }

    private function tenantId(): int
    {
        $tenantId = app(TenantContext::class)->currentTenantId();

        if ($tenantId === null || $tenantId === '') {
            throw MissingTenantContext::forModel(StockLevel::class);
        }

        return (int) $tenantId;
    }
}
