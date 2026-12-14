<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Pdf;

use RuntimeException;

final class OwnPdfPending extends RuntimeException
{
    public static function because(PdfCompletion $completion): self
    {
        return new self('The own invoice PDF is pending: '.$completion->value);
    }
}
