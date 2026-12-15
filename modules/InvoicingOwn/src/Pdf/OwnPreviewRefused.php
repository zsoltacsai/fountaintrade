<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Pdf;

use RuntimeException;

final class OwnPreviewRefused extends RuntimeException
{
    private function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }

    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
