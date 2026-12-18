<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Incoming;

final readonly class IncomingInvoiceData
{
    /**
     * @param  list<IncomingInvoiceLineData>  $lines
     * @param  list<IncomingVatSummaryData>  $vatSummaries
     */
    public function __construct(
        public string $invoiceNumber,
        public string $currencyCode,
        public ?string $supplierAddress,
        public ?string $deliveryDate,
        public ?string $paymentDate,
        public ?string $paymentMethod,
        public ?string $originalInvoiceNumber,
        public ?int $modificationIndex,
        public int $netMinor,
        public int $vatMinor,
        public int $grossMinor,
        public array $lines,
        public array $vatSummaries,
    ) {}
}
