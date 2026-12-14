<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Tests\Concerns;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Vat\VatTreatment;
use FountainTrade\Invoicing\Contracts\Country\InvoiceCountryProfile;
use FountainTrade\Invoicing\Contracts\Country\InvoiceCountryProfileRegistry;
use FountainTrade\Invoicing\Contracts\InvoiceData;
use FountainTrade\Invoicing\Contracts\InvoiceLineData;
use FountainTrade\Invoicing\Contracts\InvoiceSellerSnapshot;
use FountainTrade\Invoicing\Contracts\InvoiceStatus;
use FountainTrade\Invoicing\Contracts\InvoiceType;
use FountainTrade\InvoicingOwn\Tests\Fakes\StaticCountryProfileRegistry;
use FountainTrade\InvoicingOwn\Tests\Fakes\StubCountryProfile;
use Tests\Concerns\InteractsWithTenants;

trait PreparesOwnInvoicer
{
    use InteractsWithTenants;

    /**
     * @param  list<InvoiceCountryProfile>|null  $profiles
     */
    protected function useProfiles(?array $profiles = null): void
    {
        $this->app->instance(
            InvoiceCountryProfileRegistry::class,
            new StaticCountryProfileRegistry($profiles ?? [new StubCountryProfile('HU')]),
        );
    }

    protected function invoiceData(?string $sellerCountry = 'HU'): InvoiceData
    {
        return new InvoiceData(
            id: 1,
            tenantId: 1,
            status: InvoiceStatus::Draft,
            buyerName: 'Test Buyer',
            buyerTaxNumber: null,
            buyerCountryCode: 'HU',
            buyerPostalCode: '6720',
            buyerCity: 'Szeged',
            buyerAddressLine: 'Test utca 1.',
            currencyCode: 'HUF',
            netTotal: 1000,
            vatTotal: 270,
            grossTotal: 1270,
            note: null,
            actorId: 1,
            createdAt: CarbonImmutable::parse('2026-12-01T10:00:00+01:00'),
            updatedAt: CarbonImmutable::parse('2026-12-01T10:00:00+01:00'),
            lines: [new InvoiceLineData(1, 'Test line', '1', 1000, 2700, 1000, 270, 1270, 'db', 'HU_STANDARD', VatTreatment::Standard)],
            type: InvoiceType::Normal,
            seller: $sellerCountry === null ? null : new InvoiceSellerSnapshot('Invoice Store Ltd.', null, 'company', '12345678-2-42', null, null, null, null, 'general', $sellerCountry, '6720', 'Szeged', 'Test utca', null, '1', null, null, null, '11111111-22222222-33333333', null, null, 'wire_transfer', 8),
            providerCode: 'own',
        );
    }

    /**
     * @return list<string>
     */
    protected function allDeclarations(): array
    {
        /** @var list<string> $declarations */
        $declarations = config('invoicing-own.declarations');

        return $declarations;
    }
}
