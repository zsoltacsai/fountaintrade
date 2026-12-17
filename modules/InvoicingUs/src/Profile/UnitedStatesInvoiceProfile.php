<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingUs\Profile;

use FountainTrade\Core\Contracts\Features\FeatureContext;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Invoicing\Contracts\Country\CountryAssurance;
use FountainTrade\Invoicing\Contracts\Country\CountryDisclosure;
use FountainTrade\Invoicing\Contracts\Country\DocumentBuyer;
use FountainTrade\Invoicing\Contracts\Country\DocumentDraft;
use FountainTrade\Invoicing\Contracts\Country\InvoiceCountryProfile;
use FountainTrade\Invoicing\Contracts\Country\NumberingRules;
use FountainTrade\Invoicing\Contracts\Country\PdfTemplate;
use FountainTrade\Invoicing\Contracts\Country\ProfileViolation;
use FountainTrade\Invoicing\Contracts\Country\ReadinessIssue;
use FountainTrade\Invoicing\Contracts\Country\TaxAuthorityReporter;
use FountainTrade\Invoicing\Contracts\Country\TenantSuppliedTaxRates;
use FountainTrade\Invoicing\Contracts\InvoiceLineData;
use FountainTrade\Invoicing\Contracts\InvoiceType;

final readonly class UnitedStatesInvoiceProfile implements InvoiceCountryProfile, TenantSuppliedTaxRates
{
    public const string FLAG = 'invoicing-us.profile';

    public const string VERSION = '1.0.0';

    public const string COUNTRY = 'US';

    public const string CURRENCY = 'USD';

    public const string FLAG_DISABLED = 'profile_flag_disabled';

    public const string TAX_NAME_PATTERN = '/^[a-z][a-z0-9_-]{0,31}$/';

    public const string ZIP_PATTERN = '/^\d{5}(-\d{4})?$/';

    public const array STATES = [
        'AL', 'AK', 'AZ', 'AR', 'CA', 'CO', 'CT', 'DE', 'DC', 'FL', 'GA', 'HI', 'ID', 'IL', 'IN', 'IA', 'KS', 'KY', 'LA', 'ME', 'MD',
        'MA', 'MI', 'MN', 'MS', 'MO', 'MT', 'NE', 'NV', 'NH', 'NJ', 'NM', 'NY', 'NC', 'ND', 'OH', 'OK', 'OR', 'PA', 'RI', 'SC', 'SD',
        'TN', 'TX', 'UT', 'VT', 'VA', 'WA', 'WV', 'WI', 'WY', 'AS', 'GU', 'MP', 'PR', 'VI', 'UM',
    ];

    private const array LANGUAGES = ['en'];

    public function __construct(private FeatureFlags $features) {}

    public function countryCode(): string
    {
        return self::COUNTRY;
    }

    public function version(): string
    {
        return self::VERSION;
    }

    public function assurance(): CountryAssurance
    {
        return CountryAssurance::DocumentOnly;
    }

    public function currencies(): array
    {
        return [self::CURRENCY];
    }

    public function languages(): array
    {
        return self::LANGUAGES;
    }

    public function taxCurrency(): ?string
    {
        return null;
    }

    public function numbering(): NumberingRules
    {
        return new NumberingRules(false, '/^[A-Za-z0-9\/.-]+$/', 50, true);
    }

    public function vatCodes(): array
    {
        return ['exempt'];
    }

    public function validate(DocumentDraft $draft): array
    {
        return [
            ...$this->documentViolations($draft),
            ...$this->sellerViolations($draft),
            ...$this->buyerViolations($draft),
            ...$this->lineViolations($draft),
        ];
    }

    public function legalTexts(DocumentDraft $draft): array
    {
        return [];
    }

    public function template(): PdfTemplate
    {
        return new PdfTemplate('us.invoice', '1.0.0', [
            'title' => 'invoicing-us::pdf.labels.title',
            'title_storno' => 'invoicing-us::pdf.labels.title_storno',
            'title_modification' => 'invoicing-us::pdf.labels.title_modification',
            'number' => 'invoicing-us::pdf.labels.number',
            'tax_number' => 'invoicing-us::pdf.labels.tax_number',
            'fulfillment_date' => 'invoicing-us::pdf.labels.fulfillment_date',
            'due_date' => 'invoicing-us::pdf.labels.due_date',
            'payment_method' => 'invoicing-us::pdf.labels.payment_method',
            'unit_price' => 'invoicing-us::pdf.labels.unit_price',
            'net' => 'invoicing-us::pdf.labels.net',
            'vat_rate' => 'invoicing-us::pdf.labels.tax_rate',
            'vat' => 'invoicing-us::pdf.labels.tax',
            'gross' => 'invoicing-us::pdf.labels.gross',
            'vat_summary' => 'invoicing-us::pdf.labels.tax_summary',
            'tax_name' => 'invoicing-us::pdf.labels.tax_name',
            'appearance_electronic' => 'invoicing-us::pdf.labels.appearance_electronic',
            'appearance_paper' => 'invoicing-us::pdf.labels.appearance_paper',
        ]);
    }

    public function readiness(int $tenantId): array
    {
        if ($this->features->active(self::FLAG, new FeatureContext($tenantId))) {
            return [];
        }

        return [new ReadinessIssue(self::FLAG_DISABLED, 'invoicing-us::readiness.profile_flag_disabled')];
    }

    public function reporter(): ?TaxAuthorityReporter
    {
        return null;
    }

    public function disclosure(): CountryDisclosure
    {
        return new CountryDisclosure(
            [
                'invoicing-us::disclosure.performs.document',
                'invoicing-us::disclosure.performs.mandatory_fields',
                'invoicing-us::disclosure.performs.tenant_tax_rates',
            ],
            [
                'invoicing-us::disclosure.does_not_perform.reporting',
                'invoicing-us::disclosure.does_not_perform.tax_calculation',
                'invoicing-us::disclosure.does_not_perform.tax_obligations',
            ],
            ['invoicing-us::disclosure.notices.confirmation_pending'],
        );
    }

    /**
     * @return list<ProfileViolation>
     */
    private function documentViolations(DocumentDraft $draft): array
    {
        $violations = [];

        if ($draft->currencyCode !== self::CURRENCY) {
            $violations[] = new ProfileViolation('currency_code', 'currency_not_supported');
        }

        if ($draft->exchangeRate !== null) {
            $violations[] = new ProfileViolation('exchange_rate', 'not_allowed_for_document_currency');
        }

        if ($draft->invoiceDate === null) {
            $violations[] = new ProfileViolation('invoice_date', 'required');
        }

        if ($draft->dueDate === null) {
            $violations[] = new ProfileViolation('due_date', 'required');
        }

        if ($draft->languageCode !== null && ! in_array($draft->languageCode, self::LANGUAGES, true)) {
            $violations[] = new ProfileViolation('language_code', 'language_not_supported');
        }

        if ($draft->cashAccounting) {
            $violations[] = new ProfileViolation('cash_accounting', 'cash_accounting_not_supported');
        }

        if ($draft->type !== InvoiceType::Normal && $draft->originalInvoiceId === null) {
            $violations[] = new ProfileViolation('original_invoice_id', 'required');
        }

        if ($draft->lines === []) {
            $violations[] = new ProfileViolation('lines', 'required');
        }

        return $violations;
    }

    /**
     * @return list<ProfileViolation>
     */
    private function sellerViolations(DocumentDraft $draft): array
    {
        $seller = $draft->seller;
        $violations = [];

        if ($seller->countryCode !== self::COUNTRY) {
            $violations[] = new ProfileViolation('seller.country_code', 'seller_country_not_supported');
        }

        $required = [
            'legal_name' => $seller->legalName,
            'street_name' => $seller->streetName,
            'city' => $seller->city,
            'state' => (string) $seller->state,
            'postal_code' => $seller->postalCode,
        ];

        foreach ($required as $field => $value) {
            if (trim($value) === '') {
                $violations[] = new ProfileViolation('seller.'.$field, 'required');
            }
        }

        if (trim((string) $seller->state) !== '' && ! in_array($seller->state, self::STATES, true)) {
            $violations[] = new ProfileViolation('seller.state', 'state_invalid');
        }

        if (trim($seller->postalCode) !== '' && preg_match(self::ZIP_PATTERN, $seller->postalCode) !== 1) {
            $violations[] = new ProfileViolation('seller.postal_code', 'zip_invalid');
        }

        if (trim((string) $seller->euVatNumber) !== '') {
            $violations[] = new ProfileViolation('seller.eu_vat_number', 'not_applicable');
        }

        return $violations;
    }

    /**
     * @return list<ProfileViolation>
     */
    private function buyerViolations(DocumentDraft $draft): array
    {
        $buyer = $draft->buyer;
        $violations = [];

        if (trim($buyer->name) === '') {
            $violations[] = new ProfileViolation('buyer.name', 'required');
        }

        $hasStreet = trim((string) $buyer->addressLine) !== '' || trim((string) $buyer->street) !== '';

        if (! $hasStreet || trim((string) $buyer->city) === '' || trim((string) $buyer->postalCode) === '') {
            $violations[] = new ProfileViolation('buyer.address', 'required');
        }

        if (trim((string) $buyer->euVatNumber) !== '') {
            $violations[] = new ProfileViolation('buyer.eu_vat_number', 'not_applicable');
        }

        return [...$violations, ...$this->buyerStateViolations($buyer)];
    }

    /**
     * @return list<ProfileViolation>
     */
    private function buyerStateViolations(DocumentBuyer $buyer): array
    {
        $state = trim((string) $buyer->state);

        if ($buyer->countryCode !== self::COUNTRY) {
            return $state === '' ? [] : [new ProfileViolation('buyer.state', 'not_applicable')];
        }

        $violations = [];

        if ($state !== '' && ! in_array($buyer->state, self::STATES, true)) {
            $violations[] = new ProfileViolation('buyer.state', 'state_invalid');
        }

        $zip = trim((string) $buyer->postalCode);

        if ($zip !== '' && preg_match(self::ZIP_PATTERN, $zip) !== 1) {
            $violations[] = new ProfileViolation('buyer.postal_code', 'zip_invalid');
        }

        return $violations;
    }

    /**
     * @return list<ProfileViolation>
     */
    private function lineViolations(DocumentDraft $draft): array
    {
        $violations = [];

        foreach ($draft->lines as $index => $line) {
            $prefix = 'lines.'.($index + 1);

            foreach ($this->lineProblems($line) as $field => $code) {
                $violations[] = new ProfileViolation($prefix.'.'.$field, $code);
            }
        }

        return $violations;
    }

    /**
     * @return array<string, string>
     */
    private function lineProblems(InvoiceLineData $line): array
    {
        $problems = [];

        if (trim($line->description) === '') {
            $problems['description'] = 'required';
        }

        if ($line->vatRateCode === null || $line->vatRateCode === '') {
            $problems['vat_rate_code'] = 'required';
        } elseif (preg_match(self::TAX_NAME_PATTERN, $line->vatRateCode) !== 1) {
            $problems['vat_rate_code'] = 'tax_name_invalid';
        }

        if ($line->vatRateBasisPoints < 0 || $line->vatRateBasisPoints > 10000) {
            $problems['vat_rate'] = 'tax_rate_invalid';
        }

        return $problems;
    }
}
