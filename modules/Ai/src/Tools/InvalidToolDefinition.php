<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Tools;

use InvalidArgumentException;

final class InvalidToolDefinition extends InvalidArgumentException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
