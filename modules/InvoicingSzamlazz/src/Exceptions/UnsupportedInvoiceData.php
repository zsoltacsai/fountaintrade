<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingSzamlazz\Exceptions;

use DomainException;

final class UnsupportedInvoiceData extends DomainException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct('Számlázz.hu request cannot be created from the available invoice data.');
    }
}
