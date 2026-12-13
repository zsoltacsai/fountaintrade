<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\Fakes;

use FountainTrade\Invoicing\Contracts\Country\CountryAssurance;
use FountainTrade\Invoicing\Contracts\Country\CountryDisclosure;
use FountainTrade\Invoicing\Contracts\Country\DocumentDraft;
use FountainTrade\Invoicing\Contracts\Country\InvoiceCountryProfile;
use FountainTrade\Invoicing\Contracts\Country\LegalText;
use FountainTrade\Invoicing\Contracts\Country\NumberingRules;
use FountainTrade\Invoicing\Contracts\Country\PdfTemplate;
use FountainTrade\Invoicing\Contracts\Country\ProfileViolation;
use FountainTrade\Invoicing\Contracts\Country\ReadinessIssue;
use FountainTrade\Invoicing\Contracts\Country\TaxAuthorityReporter;

final readonly class FakeCountryProfile implements InvoiceCountryProfile
{
    /**
     * @param  list<string>  $vatCodes
     */
    public function __construct(
        private string $country = 'XA',
        private CountryAssurance $assurance = CountryAssurance::DocumentOnly,
        private array $vatCodes = ['standard'],
        private string $version = '1.0.0',
    ) {}

    public function countryCode(): string
    {
        return $this->country;
    }

    public function version(): string
    {
        return $this->version;
    }

    public function assurance(): CountryAssurance
    {
        return $this->assurance;
    }

    public function currencies(): array
    {
        return ['HUF'];
    }

    public function languages(): array
    {
        return ['hu', 'en'];
    }

    public function taxCurrency(): string
    {
        return 'HUF';
    }

    public function numbering(): NumberingRules
    {
        return new NumberingRules(true, '/^[A-Z0-9-]+$/', 50, true);
    }

    public function vatCodes(): array
    {
        return $this->vatCodes;
    }

    public function validate(DocumentDraft $draft): array
    {
        $violations = [];

        if (trim($draft->buyer->name) === '') {
            $violations[] = new ProfileViolation('buyer.name', 'required');
        }

        if (! in_array($draft->currencyCode, $this->currencies(), true)) {
            $violations[] = new ProfileViolation('currency', 'unsupported_currency');
        }

        if ($draft->lines === []) {
            $violations[] = new ProfileViolation('lines', 'required');
        }

        return $violations;
    }

    public function legalTexts(DocumentDraft $draft): array
    {
        return [new LegalText('fake.legal.footer')];
    }

    public function template(): PdfTemplate
    {
        return new PdfTemplate('fake.invoice', '1.0.0', ['title' => 'fake.invoice.title']);
    }

    public function readiness(int $tenantId): array
    {
        return $tenantId > 0 ? [] : [new ReadinessIssue('tenant_missing', 'fake.readiness.tenant_missing')];
    }

    public function reporter(): ?TaxAuthorityReporter
    {
        return $this->assurance === CountryAssurance::TaxAuthorityReporting ? new FakeTaxAuthorityReporter : null;
    }

    public function disclosure(): CountryDisclosure
    {
        return $this->assurance === CountryAssurance::TaxAuthorityReporting
            ? new CountryDisclosure(['fake.disclosure.issues', 'fake.disclosure.reports'], ['fake.disclosure.no_tax_advice'])
            : new CountryDisclosure(['fake.disclosure.issues'], ['fake.disclosure.no_reporting']);
    }
}
