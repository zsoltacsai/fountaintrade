<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\Country;

use FountainTrade\Invoicing\Contracts\Country\CountryAssurance;
use FountainTrade\Invoicing\Contracts\Country\DocumentDraft;
use FountainTrade\Invoicing\Contracts\Country\InvoiceCountryProfile;
use FountainTrade\Invoicing\Contracts\Testing\AbstractCountryProfileContract;
use FountainTrade\Invoicing\Tests\Concerns\BuildsCountryDocuments;
use FountainTrade\Invoicing\Tests\Fakes\FakeCountryProfile;

final class FakeReportingProfileContractTest extends AbstractCountryProfileContract
{
    use BuildsCountryDocuments;

    protected function profile(): InvoiceCountryProfile
    {
        return new FakeCountryProfile(assurance: CountryAssurance::TaxAuthorityReporting);
    }

    protected function validDraft(): DocumentDraft
    {
        return $this->documentDraft();
    }

    protected function invalidDraft(): DocumentDraft
    {
        return DocumentDraft::fromInvoice($this->invoiceData(['currencyCode' => 'XXX', 'buyerName' => ' ']));
    }

    protected function sampleDocumentNumber(): string
    {
        return 'FT-2026-000001';
    }
}
