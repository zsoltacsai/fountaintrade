<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Payments;

use RuntimeException;

final class CheckoutNotAllowed extends RuntimeException
{
    private function __construct(public readonly string $reason)
    {
        parent::__construct('Checkout is not allowed.');
    }

    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
