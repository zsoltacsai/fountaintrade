<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Contracts;

use InvalidArgumentException;

final class InvalidStockTransfer extends InvalidArgumentException
{
    public static function sameLocation(): self
    {
        return new self('A transfer needs two different locations.');
    }

    public static function noLines(): self
    {
        return new self('A transfer needs at least one line.');
    }

    public static function duplicateProduct(int $productId): self
    {
        return new self(sprintf('Product [%d] appears more than once in the transfer.', $productId));
    }

    public static function nonPositiveQuantity(string $quantity): self
    {
        return new self(sprintf('The transferred quantity [%s] must be positive.', $quantity));
    }
}
