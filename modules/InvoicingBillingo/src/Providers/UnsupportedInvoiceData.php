<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingBillingo\Providers;

use DomainException;

final class UnsupportedInvoiceData extends DomainException
{
    /** @param list<string> $missingFields */
    public function __construct(public readonly array $missingFields)
    {
        parent::__construct('The invoice data is incomplete for Billingo document creation.');
    }
}
