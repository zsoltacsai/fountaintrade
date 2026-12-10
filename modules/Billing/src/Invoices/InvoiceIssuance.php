<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Invoices;

final readonly class InvoiceIssuance
{
    public function __construct(
        public InvoiceIssuanceStatus $status,
        public ?string $invoicingInvoiceId = null,
    ) {}

    public static function manual(): self
    {
        return new self(InvoiceIssuanceStatus::Manual);
    }
}
