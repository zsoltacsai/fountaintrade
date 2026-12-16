<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Tests\Concerns;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Vat\VatTreatment;
use FountainTrade\Invoicing\Contracts\BuyerTaxpayerStatus;
use FountainTrade\Invoicing\Contracts\Country\DocumentBuyer;
use FountainTrade\Invoicing\Contracts\Country\DocumentDraft;
use FountainTrade\Invoicing\Contracts\Country\VatSummaryLine;
use FountainTrade\Invoicing\Contracts\InvoiceAppearance;
use FountainTrade\Invoicing\Contracts\InvoiceLineData;
use FountainTrade\Invoicing\Contracts\InvoiceSellerSnapshot;
use FountainTrade\Invoicing\Contracts\InvoiceType;

trait BuildsHungarianDrafts
{
    public const string SELLER_TAX_NUMBER = '12345676-2-42';

    public const string BUYER_TAX_NUMBER = '98765434-2-13';

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function draft(array $overrides = []): DocumentDraft
    {
        $lines = $overrides['lines'] ?? [
            new InvoiceLineData(1, 'Consulting', '1', 1000, 2700, 1000, 270, 1270, 'db', 'standard', VatTreatment::Standard),
            new InvoiceLineData(2, 'Books', '1', 2000, 500, 2000, 100, 2100, 'db', 'reduced_2', VatTreatment::Reduced),
        ];

        return new DocumentDraft(...array_replace([
            'tenantId' => 7,
            'type' => InvoiceType::Normal,
            'seller' => $this->seller(),
            'buyer' => $this->buyer(),
            'currencyCode' => 'HUF',
            'exchangeRate' => null,
            'netTotal' => 3000,
            'vatTotal' => 370,
            'grossTotal' => 3370,
            'lines' => $lines,
            'vatSummary' => [new VatSummaryLine(2700, 'standard', 1000, 270, 1270), new VatSummaryLine(500, 'reduced_2', 2000, 100, 2100)],
            'invoiceDate' => CarbonImmutable::parse('2026-12-14'),
            'fulfillmentDate' => CarbonImmutable::parse('2026-12-14'),
            'dueDate' => CarbonImmutable::parse('2026-12-22'),
            'paymentMethod' => 'transfer',
            'languageCode' => 'hu',
            'appearance' => InvoiceAppearance::Electronic,
            'cashAccounting' => false,
            'originalInvoiceId' => null,
            'note' => null,
        ], $overrides));
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function seller(array $overrides = []): InvoiceSellerSnapshot
    {
        return new InvoiceSellerSnapshot(...array_replace([
            'legalName' => 'Eladó Kft.',
            'shortName' => null,
            'companyType' => 'company',
            'taxNumber' => self::SELLER_TAX_NUMBER,
            'groupTaxNumber' => null,
            'euVatNumber' => null,
            'registrationNumber' => null,
            'statisticalCode' => null,
            'vatStatus' => 'general',
            'countryCode' => 'HU',
            'postalCode' => '6720',
            'city' => 'Szeged',
            'streetName' => 'Fő',
            'streetType' => 'utca',
            'houseNumber' => '1',
            'state' => null,
            'mailingAddress' => null,
            'bankName' => null,
            'bankAccount' => '11111111-22222222-33333333',
            'iban' => null,
            'swift' => null,
            'defaultPaymentMethod' => 'transfer',
            'defaultPaymentTermsDays' => 8,
        ], $overrides));
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function buyer(array $overrides = []): DocumentBuyer
    {
        return new DocumentBuyer(...array_replace([
            'name' => 'Vevő Zrt.',
            'taxNumber' => self::BUYER_TAX_NUMBER,
            'euVatNumber' => null,
            'taxpayerStatus' => BuyerTaxpayerStatus::DomesticTaxpayer,
            'countryCode' => 'HU',
            'postalCode' => '1051',
            'city' => 'Budapest',
            'addressLine' => 'Vevő utca 2.',
            'street' => null,
            'houseNumber' => null,
        ], $overrides));
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function privateBuyer(array $overrides = []): DocumentBuyer
    {
        return $this->buyer(array_replace(['name' => 'Kiss Anna', 'taxNumber' => null, 'taxpayerStatus' => BuyerTaxpayerStatus::PrivatePerson], $overrides));
    }
}
