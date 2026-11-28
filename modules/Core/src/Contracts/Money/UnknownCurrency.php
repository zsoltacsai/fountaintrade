<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Money;

use InvalidArgumentException;

final class UnknownCurrency extends InvalidArgumentException
{
    public static function code(string $code): self
    {
        return new self(sprintf('Unknown ISO 4217 currency code [%s].', $code));
    }
}
