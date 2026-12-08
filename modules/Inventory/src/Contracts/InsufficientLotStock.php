<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Contracts;

use RuntimeException;

final class InsufficientLotStock extends RuntimeException
{
    public static function forLot(string $lotNumber, string $available, string $requested): self
    {
        return new self("The lot [{$lotNumber}] holds {$available}, {$requested} requested.");
    }
}
