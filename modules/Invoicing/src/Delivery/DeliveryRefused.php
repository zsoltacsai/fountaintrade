<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Delivery;

use RuntimeException;

final class DeliveryRefused extends RuntimeException
{
    private function __construct(public readonly string $reason)
    {
        parent::__construct('The invoice delivery was refused: '.$reason);
    }

    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
