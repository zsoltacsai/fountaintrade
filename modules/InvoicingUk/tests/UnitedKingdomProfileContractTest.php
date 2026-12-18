<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingUk\Tests;

use FountainTrade\Invoicing\Contracts\Country\CountryAssurance;
use FountainTrade\Invoicing\Contracts\Country\DocumentDraft;
use FountainTrade\Invoicing\Contracts\Country\InvoiceCountryProfile;
use FountainTrade\Invoicing\Contracts\Testing\AbstractCountryProfileContract;
use FountainTrade\InvoicingUk\Profile\UnitedKingdomInvoiceProfile;
use FountainTrade\InvoicingUk\Tests\Concerns\BuildsBritishDrafts;
use FountainTrade\InvoicingUk\Tests\Fakes\ArrayFeatureFlags;

final class UnitedKingdomProfileContractTest extends AbstractCountryProfileContract
{
    use BuildsBritishDrafts;

    protected function profile(): InvoiceCountryProfile
    {
        return new UnitedKingdomInvoiceProfile(new ArrayFeatureFlags);
    }

    protected function validDraft(): DocumentDraft
    {
        return $this->draft();
    }

    protected function invalidDraft(): DocumentDraft
    {
        return $this->draft(['currencyCode' => 'EUR', 'buyer' => $this->buyer(['name' => ' '])]);
    }

    protected function sampleDocumentNumber(): string
    {
        return 'INV-2026-000001';
    }

    public function test_the_profile_is_document_only_without_a_reporter(): void
    {
        $profile = $this->profile();

        $this->assertSame(CountryAssurance::DocumentOnly, $profile->assurance());
        $this->assertNull($profile->reporter());
        $this->assertNull($profile->taxCurrency());
        $this->assertSame('GB', $profile->countryCode());
        $this->assertSame(['GBP'], $profile->currencies());
        $this->assertSame(['en'], $profile->languages());
    }
}
