<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingUs\Tests\Concerns;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Vat\VatTreatment;
use FountainTrade\Invoicing\Contracts\Country\DocumentBuyer;
use FountainTrade\Invoicing\Contracts\Country\DocumentDraft;
use FountainTrade\Invoicing\Contracts\Country\VatSummaryLine;
use FountainTrade\Invoicing\Contracts\InvoiceAppearance;
use FountainTrade\Invoicing\Contracts\InvoiceLineData;
use FountainTrade\Invoicing\Contracts\InvoiceSellerSnapshot;
use FountainTrade\Invoicing\Contracts\InvoiceType;

trait BuildsAmericanDrafts
{
    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function draft(array $overrides = []): DocumentDraft
    {
        $lines = $overrides['lines'] ?? [
            $this->line(1, 'sales_tax', 825, 1000),
            $this->line(2, 'city_tax', 200, 2000),
        ];

        return new DocumentDraft(...array_replace([
            'tenantId' => 7,
            'type' => InvoiceType::Normal,
            'seller' => $this->seller(),
            'buyer' => $this->buyer(),
            'currencyCode' => 'USD',
            'exchangeRate' => null,
            'netTotal' => 3000,
            'vatTotal' => 123,
            'grossTotal' => 3123,
            'lines' => $lines,
            'vatSummary' => [new VatSummaryLine(825, 'sales_tax', 1000, 82, 1082), new VatSummaryLine(200, 'city_tax', 2000, 40, 2040)],
            'invoiceDate' => CarbonImmutable::parse('2026-12-14'),
            'fulfillmentDate' => null,
            'dueDate' => CarbonImmutable::parse('2027-01-13'),
            'paymentMethod' => null,
            'languageCode' => 'en',
            'appearance' => InvoiceAppearance::Electronic,
            'cashAccounting' => false,
            'originalInvoiceId' => null,
            'note' => null,
        ], $overrides));
    }

    protected function line(int $id, ?string $code, int $rateBasisPoints, int $net, ?string $description = null): InvoiceLineData
    {
        $tax = intdiv($net * $rateBasisPoints + 5000, 10000);

        return new InvoiceLineData($id, $description ?? 'Consulting '.$id, '1', $net, $rateBasisPoints, $net, $tax, $net + $tax, null, $code, VatTreatment::Unclassified);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function seller(array $overrides = []): InvoiceSellerSnapshot
    {
        return new InvoiceSellerSnapshot(...array_replace([
            'legalName' => 'Acme Supplies LLC',
            'shortName' => null,
            'companyType' => 'company',
            'taxNumber' => null,
            'groupTaxNumber' => null,
            'euVatNumber' => null,
            'registrationNumber' => null,
            'statisticalCode' => null,
            'vatStatus' => 'general',
            'countryCode' => 'US',
            'postalCode' => '78701',
            'city' => 'Austin',
            'streetName' => 'Congress Avenue',
            'streetType' => null,
            'houseNumber' => '100',
            'state' => 'TX',
            'mailingAddress' => null,
            'bankName' => null,
            'bankAccount' => null,
            'iban' => null,
            'swift' => null,
            'defaultPaymentMethod' => 'transfer',
            'defaultPaymentTermsDays' => 30,
        ], $overrides));
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function buyer(array $overrides = []): DocumentBuyer
    {
        return new DocumentBuyer(...array_replace([
            'name' => 'Globex Corporation',
            'taxNumber' => null,
            'euVatNumber' => null,
            'taxpayerStatus' => null,
            'countryCode' => 'US',
            'postalCode' => '10001',
            'city' => 'New York',
            'addressLine' => '1 Main Street',
            'street' => null,
            'houseNumber' => null,
        ], $overrides));
    }
}
