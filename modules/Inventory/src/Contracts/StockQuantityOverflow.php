<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Contracts;

use RuntimeException;

final class StockQuantityOverflow extends RuntimeException
{
    public static function forLevel(int $locationId, int $productId, string $available, string $requested): self
    {
        return new self(sprintf(
            'Stock at location [%d] for product [%d] would exceed the supported range: available %s, requested %s.',
            $locationId,
            $productId,
            $available,
            $requested,
        ));
    }
}
