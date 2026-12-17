<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts\Country;

use Carbon\CarbonImmutable;
use FountainTrade\Invoicing\Contracts\InvalidInvoice;
use FountainTrade\Invoicing\Contracts\InvoiceAppearance;
use FountainTrade\Invoicing\Contracts\InvoiceData;
use FountainTrade\Invoicing\Contracts\InvoiceLineData;
use FountainTrade\Invoicing\Contracts\InvoiceSellerSnapshot;
use FountainTrade\Invoicing\Contracts\InvoiceType;

final readonly class DocumentDraft
{
    /**
     * @param  list<InvoiceLineData>  $lines
     * @param  list<VatSummaryLine>  $vatSummary
     */
    public function __construct(
        public int $tenantId,
        public InvoiceType $type,
        public InvoiceSellerSnapshot $seller,
        public DocumentBuyer $buyer,
        public string $currencyCode,
        public ?DocumentExchangeRate $exchangeRate,
        public int $netTotal,
        public int $vatTotal,
        public int $grossTotal,
        public array $lines,
        public array $vatSummary,
        public ?CarbonImmutable $invoiceDate,
        public ?CarbonImmutable $fulfillmentDate,
        public ?CarbonImmutable $dueDate,
        public ?string $paymentMethod,
        public ?string $languageCode,
        public ?InvoiceAppearance $appearance,
        public bool $cashAccounting,
        public ?int $originalInvoiceId,
        public ?string $note,
    ) {}

    public static function fromInvoice(InvoiceData $invoice, ?InvoiceSellerSnapshot $seller = null): self
    {
        $seller ??= $invoice->seller;

        if ($seller === null) {
            throw InvalidInvoice::missingSellerProfile();
        }

        return new self(
            tenantId: $invoice->tenantId,
            type: $invoice->type,
            seller: $seller,
            buyer: new DocumentBuyer(
                name: $invoice->buyerName,
                taxNumber: $invoice->buyerTaxNumber,
                euVatNumber: $invoice->buyerEuVatNumber,
                taxpayerStatus: $invoice->buyerTaxpayerStatus,
                countryCode: $invoice->buyerCountryCode,
                postalCode: $invoice->buyerPostalCode,
                city: $invoice->buyerCity,
                addressLine: $invoice->buyerAddressLine,
                street: $invoice->buyerStreet,
                houseNumber: $invoice->buyerHouseNumber,
                state: $invoice->buyerState,
            ),
            currencyCode: $invoice->currencyCode,
            exchangeRate: $invoice->exchangeRate === null || $invoice->exchangeRateSource === null || $invoice->exchangeRateDate === null
                ? null
                : new DocumentExchangeRate($invoice->exchangeRate, $invoice->exchangeRateSource, $invoice->exchangeRateDate),
            netTotal: $invoice->netTotal,
            vatTotal: $invoice->vatTotal,
            grossTotal: $invoice->grossTotal,
            lines: $invoice->lines,
            vatSummary: VatSummaryLine::group($invoice->lines),
            invoiceDate: $invoice->invoiceDate,
            fulfillmentDate: $invoice->fulfillmentDate,
            dueDate: $invoice->dueDate,
            paymentMethod: $invoice->paymentMethod,
            languageCode: $invoice->languageCode,
            appearance: $invoice->appearance,
            cashAccounting: $invoice->cashAccounting,
            originalInvoiceId: $invoice->originalInvoiceId,
            note: $invoice->note,
        );
    }

    public function taxCurrencyConverter(?string $taxCurrency): ?TaxCurrencyConverter
    {
        if ($taxCurrency === null || $this->exchangeRate === null || $this->currencyCode === $taxCurrency) {
            return null;
        }

        return new TaxCurrencyConverter($this->currencyCode, $taxCurrency, $this->exchangeRate->rate);
    }
}
