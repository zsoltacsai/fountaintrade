<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Contracts;

use RuntimeException;

final class OperationKeyReused extends RuntimeException
{
    public static function forKey(string $key): self
    {
        return new self(sprintf('The operation key [%s] was already used for a different request.', $key));
    }
}
