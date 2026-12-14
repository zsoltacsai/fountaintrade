<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Numbering;

use RuntimeException;

final class NumberingRefused extends RuntimeException
{
    private function __construct(public readonly string $reason)
    {
        parent::__construct('The own invoice numbering change was refused.');
    }

    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
