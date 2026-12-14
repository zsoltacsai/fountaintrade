<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Import;

use FountainTrade\Channels\Models\ProductLink;
use FountainTrade\Core\Contracts\Import\ImportRevertGuard;

final readonly class ProductLinkReferenceGuard implements ImportRevertGuard
{
    public function isReferenced(string $target, int $entityId): bool
    {
        return match ($target) {
            'products' => ProductLink::query()->where('product_id', $entityId)->exists(),
            default => false,
        };
    }
}
