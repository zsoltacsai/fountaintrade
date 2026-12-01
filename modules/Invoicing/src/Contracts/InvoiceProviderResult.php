<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts;

final readonly class InvoiceProviderResult
{
    public function __construct(
        public InvoiceStatus $status,
        public ?string $providerInvoiceId,
        public ?string $invoiceNumber,
        public ?string $messageCode = null,
    ) {}
}
