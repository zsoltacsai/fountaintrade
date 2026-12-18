<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Incoming;

use RuntimeException;

final class IncomingInvoiceUnreadable extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }
}
