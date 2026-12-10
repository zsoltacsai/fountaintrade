<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Subscriptions;

use RuntimeException;

final class ChangeNotAllowed extends RuntimeException
{
    private function __construct(public readonly string $reason)
    {
        parent::__construct('Subscription change not allowed: '.$reason);
    }

    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
