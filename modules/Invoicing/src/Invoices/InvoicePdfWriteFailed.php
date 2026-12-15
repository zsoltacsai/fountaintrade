<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Invoices;

use RuntimeException;

final class InvoicePdfWriteFailed extends RuntimeException
{
    public static function forInvoice(int $invoiceId): self
    {
        return new self(sprintf('The PDF of invoice %d could not be written to the object store.', $invoiceId));
    }
}
