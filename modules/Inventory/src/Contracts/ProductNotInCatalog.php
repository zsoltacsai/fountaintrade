<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Contracts;

use RuntimeException;

final class ProductNotInCatalog extends RuntimeException
{
    public static function forProduct(int|string $productId): self
    {
        return new self(sprintf('Product [%s] is not visible in the current tenant catalogue.', $productId));
    }
}
