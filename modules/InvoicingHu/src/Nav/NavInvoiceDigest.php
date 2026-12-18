<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Nav;

final readonly class NavInvoiceDigest
{
    public function __construct(
        public string $invoiceNumber,
        public string $supplierTaxNumber,
        public ?string $supplierName,
        public ?string $customerTaxNumber,
        public ?string $customerName,
        public string $issueDate,
        public ?string $deliveryDate,
        public ?string $paymentDate,
        public ?string $paymentMethod,
        public string $currencyCode,
        public string $category,
        public string $operation,
        public ?string $netAmountHuf,
        public ?string $vatAmountHuf,
        public ?string $transactionId,
        public ?string $originalInvoiceNumber,
        public ?int $modificationIndex,
        public ?string $insertedAt,
    ) {}
}
