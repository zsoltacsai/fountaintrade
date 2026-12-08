<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Contracts;

use InvalidArgumentException;

final class InvalidStockLot extends InvalidArgumentException
{
    public static function badLotNumber(): self
    {
        return new self('The lot number must be 1 to 64 printable characters.');
    }

    public static function badExpiry(string $value): self
    {
        return new self("The expiry date [{$value}] is not a valid Y-m-d date.");
    }

    public static function expiryMismatch(string $lotNumber): self
    {
        return new self("The lot [{$lotNumber}] already exists with a different expiry date.");
    }

    public static function quantityMismatch(): self
    {
        return new self('The lot quantities must be positive and must not exceed the movement quantity.');
    }

    public static function expired(string $lotNumber): self
    {
        return new self("The lot [{$lotNumber}] is expired and cannot be issued.");
    }
}
