<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Money;

use InvalidArgumentException;

final class CurrencyMismatch extends InvalidArgumentException
{
    public static function between(Currency $expected, Currency $actual): self
    {
        return new self(sprintf('Cannot operate on [%s] and [%s] without currency conversion.', $expected->code, $actual->code));
    }
}
