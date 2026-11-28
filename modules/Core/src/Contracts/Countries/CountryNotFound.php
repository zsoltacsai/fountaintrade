<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Countries;

use InvalidArgumentException;

final class CountryNotFound extends InvalidArgumentException
{
    public static function code(string $code): self
    {
        return new self(sprintf('Country [%s] was not found.', $code));
    }
}
