<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingUk\Tests\Concerns;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Vat\VatTreatment;
use FountainTrade\Invoicing\Contracts\Country\DocumentBuyer;
use FountainTrade\Invoicing\Contracts\Country\DocumentDraft;
use FountainTrade\Invoicing\Contracts\Country\VatSummaryLine;
use FountainTrade\Invoicing\Contracts\InvoiceAppearance;
use FountainTrade\Invoicing\Contracts\InvoiceLineData;
use FountainTrade\Invoicing\Contracts\InvoiceSellerSnapshot;
use FountainTrade\Invoicing\Contracts\InvoiceType;

trait BuildsBritishDrafts
{
    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function draft(array $overrides = []): DocumentDraft
    {
        $lines = $overrides['lines'] ?? [
            $this->line(1, 'standard', 2000, 1000),
            $this->line(2, 'reduced', 500, 2000),
        ];

        return new DocumentDraft(...array_replace([
            'tenantId' => 7,
            'type' => InvoiceType::Normal,
            'seller' => $this->seller(),
            'buyer' => $this->buyer(),
            'currencyCode' => 'GBP',
            'exchangeRate' => null,
            'netTotal' => 3000,
            'vatTotal' => 300,
            'grossTotal' => 3300,
            'lines' => $lines,
            'vatSummary' => [new VatSummaryLine(2000, 'standard', 1000, 200, 1200), new VatSummaryLine(500, 'reduced', 2000, 100, 2100)],
            'invoiceDate' => CarbonImmutable::parse('2026-12-14'),
            'fulfillmentDate' => CarbonImmutable::parse('2026-12-14'),
            'dueDate' => null,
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
            'legalName' => 'Acme Supplies Ltd',
            'shortName' => null,
            'companyType' => 'company',
            'taxNumber' => 'GB123456789',
            'groupTaxNumber' => null,
            'euVatNumber' => null,
            'registrationNumber' => null,
            'statisticalCode' => null,
            'vatStatus' => 'general',
            'countryCode' => 'GB',
            'postalCode' => 'SW1A 1AA',
            'city' => 'London',
            'streetName' => 'Downing Street',
            'streetType' => null,
            'houseNumber' => '10',
            'state' => null,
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
            'name' => 'Globex Limited',
            'taxNumber' => null,
            'euVatNumber' => null,
            'taxpayerStatus' => null,
            'countryCode' => 'GB',
            'postalCode' => 'M1 1AE',
            'city' => 'Manchester',
            'addressLine' => '1 High Street',
            'street' => null,
            'houseNumber' => null,
        ], $overrides));
    }
}
