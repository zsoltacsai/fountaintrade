<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\Fakes;

use FountainTrade\Invoicing\Contracts\Country\CountryAssurance;
use FountainTrade\Invoicing\Contracts\Country\CountryDisclosure;
use FountainTrade\Invoicing\Contracts\Country\DocumentDraft;
use FountainTrade\Invoicing\Contracts\Country\InvoiceCountryProfile;
use FountainTrade\Invoicing\Contracts\Country\NumberingRules;
use FountainTrade\Invoicing\Contracts\Country\PdfTemplate;
use FountainTrade\Invoicing\Contracts\Country\ProfileViolation;
use FountainTrade\Invoicing\Contracts\Country\ReadinessIssue;
use FountainTrade\Invoicing\Contracts\Country\TaxAuthorityReporter;
use FountainTrade\Invoicing\Contracts\Country\TenantSuppliedTaxRates;

final readonly class FakeTenantRatesProfile implements InvoiceCountryProfile, TenantSuppliedTaxRates
{
    private FakeCountryProfile $inner;

    public function __construct(private string $country, private bool $ready = true)
    {
        $this->inner = new FakeCountryProfile($country, CountryAssurance::DocumentOnly, ['exempt']);
    }

    public function countryCode(): string
    {
        return $this->country;
    }

    public function version(): string
    {
        return $this->inner->version();
    }

    public function assurance(): CountryAssurance
    {
        return $this->inner->assurance();
    }

    public function currencies(): array
    {
        return $this->inner->currencies();
    }

    public function languages(): array
    {
        return $this->inner->languages();
    }

    public function taxCurrency(): ?string
    {
        return null;
    }

    public function numbering(): NumberingRules
    {
        return $this->inner->numbering();
    }

    public function vatCodes(): array
    {
        return $this->inner->vatCodes();
    }

    public function validate(DocumentDraft $draft): array
    {
        $violations = [];

        foreach ($draft->lines as $index => $line) {
            if ($line->vatRateCode === null || $line->vatRateBasisPoints < 0 || $line->vatRateBasisPoints > 10000) {
                $violations[] = new ProfileViolation('lines.'.($index + 1).'.vat_rate', 'tax_rate_invalid');
            }
        }

        return $violations;
    }

    public function legalTexts(DocumentDraft $draft): array
    {
        return $this->inner->legalTexts($draft);
    }

    public function template(): PdfTemplate
    {
        return $this->inner->template();
    }

    public function readiness(int $tenantId): array
    {
        return $this->ready ? $this->inner->readiness($tenantId) : [new ReadinessIssue('profile_flag_disabled', 'fake.readiness.flag')];
    }

    public function reporter(): ?TaxAuthorityReporter
    {
        return null;
    }

    public function disclosure(): CountryDisclosure
    {
        return $this->inner->disclosure();
    }
}
