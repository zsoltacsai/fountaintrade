<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\Concerns;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Vat\VatTreatment;
use FountainTrade\Invoicing\Contracts\Country\DocumentDraft;
use FountainTrade\Invoicing\Contracts\InvoiceData;
use FountainTrade\Invoicing\Contracts\InvoiceLineData;
use FountainTrade\Invoicing\Contracts\InvoiceSellerSnapshot;
use FountainTrade\Invoicing\Contracts\InvoiceStatus;

trait BuildsCountryDocuments
{
    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function invoiceData(array $overrides = []): InvoiceData
    {
        $now = CarbonImmutable::parse('2026-12-13 10:00:00');

        return new InvoiceData(...array_replace([
            'id' => 1,
            'tenantId' => 7,
            'status' => InvoiceStatus::Draft,
            'buyerName' => 'Kiss Anna',
            'buyerTaxNumber' => null,
            'buyerCountryCode' => 'HU',
            'buyerPostalCode' => '1051',
            'buyerCity' => 'Budapest',
            'buyerAddressLine' => 'Fő utca 1.',
            'currencyCode' => 'HUF',
            'netTotal' => 3000,
            'vatTotal' => 540,
            'grossTotal' => 3540,
            'note' => null,
            'actorId' => null,
            'createdAt' => $now,
            'updatedAt' => $now,
            'lines' => [
                new InvoiceLineData(1, 'Consulting', '1', 1000, 2700, 1000, 270, 1270, 'db', 'standard', VatTreatment::Standard),
                new InvoiceLineData(2, 'Workshop', '1', 1000, 2700, 1000, 270, 1270, 'db', 'standard', VatTreatment::Standard),
                new InvoiceLineData(3, 'Books', '1', 1000, 500, 1000, 0, 1000, 'db', 'reduced_2', VatTreatment::Reduced),
            ],
            'seller' => $this->sellerSnapshot(),
            'invoiceDate' => CarbonImmutable::parse('2026-12-13'),
            'buyerEmail' => 'anna@example.test',
        ], $overrides));
    }

    protected function documentDraft(): DocumentDraft
    {
        return DocumentDraft::fromInvoice($this->invoiceData());
    }

    protected function sellerSnapshot(): InvoiceSellerSnapshot
    {
        return new InvoiceSellerSnapshot(
            legalName: 'Seller Kft.',
            shortName: null,
            companyType: 'limited_company',
            taxNumber: '12345678-2-42',
            groupTaxNumber: null,
            euVatNumber: null,
            registrationNumber: null,
            statisticalCode: null,
            vatStatus: 'standard',
            countryCode: 'HU',
            postalCode: '1051',
            city: 'Budapest',
            streetName: 'Fő',
            streetType: 'utca',
            houseNumber: '1',
            state: null,
            mailingAddress: null,
            bankName: null,
            bankAccount: null,
            iban: null,
            swift: null,
            defaultPaymentMethod: 'transfer',
            defaultPaymentTermsDays: 8,
        );
    }
}
