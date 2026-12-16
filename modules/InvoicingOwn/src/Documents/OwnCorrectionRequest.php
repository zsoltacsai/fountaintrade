<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Documents;

use FountainTrade\Invoicing\Contracts\InvoiceType;

final readonly class OwnCorrectionRequest
{
    public function __construct(
        public InvoiceType $type,
        public int $originalInvoiceId,
    ) {}
}
