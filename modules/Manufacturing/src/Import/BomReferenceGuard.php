<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Import;

use FountainTrade\Core\Contracts\Import\ImportRevertGuard;
use FountainTrade\Manufacturing\Models\Bom;
use FountainTrade\Manufacturing\Models\BomLine;
use FountainTrade\Manufacturing\Models\BomLineSubstitute;

final readonly class BomReferenceGuard implements ImportRevertGuard
{
    public function isReferenced(string $target, int $entityId): bool
    {
        return match ($target) {
            'products' => Bom::query()->where('product_id', $entityId)->exists()
                || BomLine::query()->where('component_product_id', $entityId)->exists()
                || BomLineSubstitute::query()->where('substitute_product_id', $entityId)->exists(),
            default => false,
        };
    }
}
