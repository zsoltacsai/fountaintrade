<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts;

use Carbon\CarbonImmutable;

final readonly class InvoiceProviderResult
{
    public function __construct(
        public InvoiceStatus $status,
        public ?string $providerInvoiceId,
        public ?string $invoiceNumber,
        public ?string $messageCode = null,
        public ?CarbonImmutable $issuedAt = null,
        public ?CarbonImmutable $invoiceDate = null,
    ) {}
}
