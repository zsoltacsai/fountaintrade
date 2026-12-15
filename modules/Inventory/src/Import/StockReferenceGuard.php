<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Import;

use FountainTrade\Core\Contracts\Import\ImportRevertGuard;
use FountainTrade\Inventory\Models\StockLevel;
use FountainTrade\Inventory\Models\StockMovement;
use FountainTrade\Inventory\Models\StockTakeLine;
use FountainTrade\Inventory\Models\StockThreshold;

final readonly class StockReferenceGuard implements ImportRevertGuard
{
    public function isReferenced(string $target, int $entityId): bool
    {
        if ($target !== 'products') {
            return false;
        }

        return StockLevel::query()->where('product_id', $entityId)->exists()
            || StockMovement::query()->where('product_id', $entityId)->exists()
            || StockThreshold::query()->where('product_id', $entityId)->exists()
            || StockTakeLine::query()->where('product_id', $entityId)->exists();
    }
}
