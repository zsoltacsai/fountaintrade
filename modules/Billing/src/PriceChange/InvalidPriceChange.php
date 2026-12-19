<?php

declare(strict_types=1);

namespace FountainTrade\Billing\PriceChange;

use RuntimeException;

final class InvalidPriceChange extends RuntimeException
{
    public const string DISABLED = 'disabled';

    public const string NOT_ACTIVE = 'not_active';

    private function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }

    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
