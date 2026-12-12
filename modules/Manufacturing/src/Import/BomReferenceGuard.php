<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Import;

use FountainTrade\Core\Contracts\Import\ImportRevertGuard;
use FountainTrade\Manufacturing\Models\Bom;
use FountainTrade\Manufacturing\Models\BomLine;
use FountainTrade\Manufacturing\Models\BomLineSubstitute;
use FountainTrade\Manufacturing\Models\BomOutput;
use FountainTrade\Manufacturing\Models\ProductionOrder;
use FountainTrade\Manufacturing\Models\ProductionOrderComponent;

final readonly class BomReferenceGuard implements ImportRevertGuard
{
    public function isReferenced(string $target, int $entityId): bool
    {
        return match ($target) {
            'products' => Bom::query()->where('product_id', $entityId)->exists()
                || BomLine::query()->where('component_product_id', $entityId)->exists()
                || BomOutput::query()->where('product_id', $entityId)->exists()
                || BomLineSubstitute::query()->where('substitute_product_id', $entityId)->exists()
                || ProductionOrder::query()->where('product_id', $entityId)->exists()
                || ProductionOrderComponent::query()->where('component_product_id', $entityId)->exists(),
            default => false,
        };
    }
}
