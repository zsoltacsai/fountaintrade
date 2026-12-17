<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts;

use Carbon\CarbonImmutable;

final readonly class InvoiceData
{
    /**
     * @param  list<InvoiceLineData>  $lines
     */
    public function __construct(
        public int $id,
        public int $tenantId,
        public InvoiceStatus $status,
        public string $buyerName,
        public ?string $buyerTaxNumber,
        public string $buyerCountryCode,
        public ?string $buyerPostalCode,
        public ?string $buyerCity,
        public ?string $buyerAddressLine,
        public string $currencyCode,
        public int $netTotal,
        public int $vatTotal,
        public int $grossTotal,
        public ?string $note,
        public ?int $actorId,
        public CarbonImmutable $createdAt,
        public CarbonImmutable $updatedAt,
        public array $lines,
        public ?string $invoiceNumber = null,
        public InvoiceType $type = InvoiceType::Normal,
        public ?CarbonImmutable $issuedAt = null,
        public ?int $originalInvoiceId = null,
        public ?string $providerCode = null,
        public ?string $providerInvoiceId = null,
        public ?string $pdfPath = null,
        public ?InvoiceSellerSnapshot $seller = null,
        public ?CarbonImmutable $fulfillmentDate = null,
        public ?CarbonImmutable $dueDate = null,
        public ?string $paymentMethod = null,
        public ?string $languageCode = null,
        public ?CarbonImmutable $issueAttemptedAt = null,
        public ?CarbonImmutable $invoiceDate = null,
        public ?string $buyerStreet = null,
        public ?string $buyerHouseNumber = null,
        public ?string $buyerEmail = null,
        public ?string $buyerEuVatNumber = null,
        public ?BuyerTaxpayerStatus $buyerTaxpayerStatus = null,
        public ?InvoiceAppearance $appearance = null,
        public bool $cashAccounting = false,
        public ?string $exchangeRate = null,
        public ?string $exchangeRateSource = null,
        public ?CarbonImmutable $exchangeRateDate = null,
        public ?string $providerMessageCode = null,
        public ?int $taxTotalTaxCurrency = null,
        public ?string $buyerState = null,
    ) {}
}
