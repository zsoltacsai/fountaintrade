<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Exports;

use RuntimeException;

final class ExportRefused extends RuntimeException
{
    private function __construct(public readonly string $reason)
    {
        parent::__construct('The export was refused: '.$reason);
    }

    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
