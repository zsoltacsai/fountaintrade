<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts;

final readonly class ExternalInvoiceDraft
{
    /**
     * @param  list<ExternalInvoiceLine>  $lines
     * @param  array{net: int, vat: int, gross: int}|null  $expectedTotals
     */
    public function __construct(
        public string $source,
        public string $reference,
        public string $currency,
        public string $buyerName,
        public string $buyerCountryCode,
        public array $lines,
        public ?string $buyerTaxNumber = null,
        public ?string $buyerPostalCode = null,
        public ?string $buyerCity = null,
        public ?string $buyerAddressLine = null,
        public ?string $buyerEmail = null,
        public ?string $buyerEuVatNumber = null,
        public ?string $buyerTaxpayerStatus = null,
        public ?string $note = null,
        public ?string $fulfillmentDate = null,
        public ?string $dueDate = null,
        public ?string $paymentMethod = null,
        public ?string $languageCode = null,
        public ?array $expectedTotals = null,
    ) {}
}
