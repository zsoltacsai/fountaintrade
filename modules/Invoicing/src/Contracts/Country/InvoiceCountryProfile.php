<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts\Country;

interface InvoiceCountryProfile
{
    public const string TAG = 'invoicing.country-profiles';

    public function countryCode(): string;

    public function version(): string;

    public function assurance(): CountryAssurance;

    /**
     * @return list<string>
     */
    public function currencies(): array;

    /**
     * @return list<string>
     */
    public function languages(): array;

    public function taxCurrency(): ?string;

    public function numbering(): NumberingRules;

    /**
     * @return list<string>
     */
    public function vatCodes(): array;

    /**
     * @return list<ProfileViolation>
     */
    public function validate(DocumentDraft $draft): array;

    /**
     * @return list<LegalText>
     */
    public function legalTexts(DocumentDraft $draft): array;

    public function template(): PdfTemplate;

    /**
     * @return list<ReadinessIssue>
     */
    public function readiness(int $tenantId): array;

    public function reporter(): ?TaxAuthorityReporter;

    public function disclosure(): CountryDisclosure;
}
