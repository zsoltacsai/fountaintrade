<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Pdf;

use RuntimeException;
use Throwable;

final class PdfRenderFailed extends RuntimeException
{
    public static function because(string $reason, ?Throwable $previous = null): self
    {
        return new self($reason, 0, $previous);
    }
}
