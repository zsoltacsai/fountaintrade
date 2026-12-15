<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Sales;

use RuntimeException;

final class SaleKeyConflict extends RuntimeException
{
    public static function differentRequest(): self
    {
        return new self('The sale key was already used for a different sale.');
    }
}
