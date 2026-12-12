<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Contracts;

use InvalidArgumentException;

final class InvalidStockMovement extends InvalidArgumentException
{
    public static function zeroQuantity(): self
    {
        return new self('A stock movement cannot have a zero quantity.');
    }

    public static function wrongDirection(StockMovementReason $reason, string $quantity): self
    {
        return new self(sprintf('A %s movement cannot use the quantity %s.', $reason->value, $quantity));
    }

    public static function negativeStockNotAllowed(StockMovementReason $reason): self
    {
        return new self(sprintf('A %s movement cannot take the stock below zero.', $reason->value));
    }

    public static function badSourceReference(): self
    {
        return new self('A stock movement source needs both a type of lowercase letters, digits, dots or underscores (at most 64 characters) and a positive identifier.');
    }

    public static function malformedQuantity(string $quantity): self
    {
        return new self(sprintf('The quantity [%s] must be a decimal with at most three fractional digits.', $quantity));
    }
}
