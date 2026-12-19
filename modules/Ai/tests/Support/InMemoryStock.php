<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Tests\Support;

use Carbon\CarbonImmutable;
use FountainTrade\Inventory\Contracts\LocationData;
use FountainTrade\Inventory\Contracts\LocationDirectory;
use FountainTrade\Inventory\Contracts\LowStockItem;
use FountainTrade\Inventory\Contracts\LowStockMonitor;
use FountainTrade\Inventory\Contracts\LowStockSummary;
use FountainTrade\Inventory\Contracts\StockLedger;
use FountainTrade\Inventory\Contracts\StockLevelData;
use FountainTrade\Inventory\Contracts\StockMovementData;
use FountainTrade\Inventory\Contracts\StockMovementInput;
use FountainTrade\Inventory\Contracts\StockMovementReason;
use LogicException;

final class InMemoryStock implements LocationDirectory, LowStockMonitor, StockLedger
{
    /**
     * @var array<int, LocationData>
     */
    private array $locations = [];

    /**
     * @var array<string, string>
     */
    private array $levels = [];

    /**
     * @var array<string, list<StockMovementData>>
     */
    private array $movements = [];

    /**
     * @var list<LowStockItem>
     */
    private array $low = [];

    private int $nextMovementId = 1;

    public function location(int $id, bool $active = true): self
    {
        $this->locations[$id] = new LocationData($id, 1, 'L'.$id, 'Location '.$id, null, null, null, null, $active);

        return $this;
    }

    public function level(int|string $locationId, int|string $productId): ?StockLevelData
    {
        $key = $locationId.':'.$productId;

        return isset($this->levels[$key]) ? new StockLevelData(1, (int) $locationId, (int) $productId, $this->levels[$key], null) : null;
    }

    public function withLevel(int $locationId, int $productId, string $quantity): self
    {
        $this->levels[$locationId.':'.$productId] = $quantity;

        return $this;
    }

    public function withMovement(int $locationId, int $productId, string $quantity, StockMovementReason $reason, CarbonImmutable $at, bool $resultedNegative = false): self
    {
        $this->movements[$locationId.':'.$productId][] = new StockMovementData(
            id: $this->nextMovementId++,
            tenantId: 1,
            locationId: $locationId,
            productId: $productId,
            quantity: $quantity,
            reason: $reason,
            note: null,
            actorId: null,
            occurredAt: $at,
            resultedNegative: $resultedNegative,
        );

        return $this;
    }

    public function withLowStock(LowStockItem $item): self
    {
        $this->low[] = $item;

        return $this;
    }

    public function find(int|string $id): ?LocationData
    {
        return $this->locations[(int) $id] ?? null;
    }

    public function all(): array
    {
        return array_values($this->locations);
    }

    public function levelsAt(int|string $locationId): array
    {
        $levels = [];

        foreach ($this->levels as $key => $quantity) {
            [$location, $product] = array_map(intval(...), explode(':', $key));

            if ($location === (int) $locationId) {
                $levels[] = new StockLevelData(1, $location, $product, $quantity, null);
            }
        }

        return $levels;
    }

    public function history(int|string $locationId, int|string $productId, int $limit = 20): array
    {
        $movements = $this->movements[$locationId.':'.$productId] ?? [];
        usort($movements, static fn (StockMovementData $a, StockMovementData $b): int => [$b->occurredAt->getTimestamp(), $b->id] <=> [$a->occurredAt->getTimestamp(), $a->id]);

        return array_slice($movements, 0, $limit);
    }

    public function record(StockMovementInput $movement): StockMovementData
    {
        throw new LogicException('The in-memory stock is read only.');
    }

    public function threshold(int|string $locationId, int|string $productId): ?string
    {
        return null;
    }

    public function setThreshold(int|string $locationId, int|string $productId, ?string $minQuantity, ?int $actorId = null): void
    {
        throw new LogicException('The in-memory stock is read only.');
    }

    public function lowStock(int|string|null $locationId = null): array
    {
        return $this->low;
    }

    public function mostUrgent(int $limit): LowStockSummary
    {
        return new LowStockSummary(count($this->low), array_slice($this->low, 0, $limit));
    }
}
