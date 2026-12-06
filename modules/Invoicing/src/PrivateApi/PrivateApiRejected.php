<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\PrivateApi;

use RuntimeException;

final class PrivateApiRejected extends RuntimeException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
