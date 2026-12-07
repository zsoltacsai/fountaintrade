<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Contracts;

use RuntimeException;

final class InvalidStockTake extends RuntimeException
{
    public static function alreadyOpen(int $locationId): self
    {
        return new self(sprintf('Location [%d] already has an open stock take.', $locationId));
    }

    public static function notOpen(int $stockTakeId): self
    {
        return new self(sprintf('Stock take [%d] is not open.', $stockTakeId));
    }

    public static function negativeCount(string $quantity): self
    {
        return new self(sprintf('The counted quantity [%s] cannot be negative.', $quantity));
    }

    public static function emptyCount(int $stockTakeId): self
    {
        return new self(sprintf('Stock take [%d] has no counted products.', $stockTakeId));
    }
}
