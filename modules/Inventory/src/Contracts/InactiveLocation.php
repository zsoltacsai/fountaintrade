<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Contracts;

use RuntimeException;

final class InactiveLocation extends RuntimeException
{
    public static function forMovement(int $locationId): self
    {
        return new self(sprintf('Location [%d] is inactive and cannot receive stock movements.', $locationId));
    }
}
