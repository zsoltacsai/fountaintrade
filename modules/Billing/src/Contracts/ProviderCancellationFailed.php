<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Contracts;

use RuntimeException;

final class ProviderCancellationFailed extends RuntimeException
{
    private function __construct(string $message, public readonly string $reason)
    {
        parent::__construct($message);
    }

    public static function because(string $reason): self
    {
        return new self('The payment provider subscription could not be cancelled: '.$reason.'.', $reason);
    }
}
