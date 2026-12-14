<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Activation;

use RuntimeException;

final class ActivationRefused extends RuntimeException
{
    private function __construct(public readonly string $reason)
    {
        parent::__construct('The own invoicer activation was refused.');
    }

    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
