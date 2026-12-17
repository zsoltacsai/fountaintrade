<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts;

final readonly class ExternalDraftResult
{
    public function __construct(
        public int $invoiceId,
        public InvoiceStatus $status,
        public bool $created,
    ) {}
}
