<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Import;

use FountainTrade\Core\Contracts\Import\ImportRevertGuard;
use FountainTrade\Pos\Models\Sale;
use FountainTrade\Pos\Models\SaleLine;
use FountainTrade\Pos\Models\SaleReturnLine;

final readonly class SaleReferenceGuard implements ImportRevertGuard
{
    public function isReferenced(string $target, int $entityId): bool
    {
        return match ($target) {
            'customers' => Sale::query()->where('customer_id', $entityId)->exists(),
            'products' => SaleLine::query()->where('product_id', $entityId)->exists()
                || SaleReturnLine::query()->where('product_id', $entityId)->exists(),
            default => false,
        };
    }
}
