<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingUk\Profile;

use FountainTrade\Core\Contracts\Features\FeatureContext;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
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
use FountainTrade\Invoicing\Contracts\InvoiceLineData;
use FountainTrade\Invoicing\Contracts\InvoiceType;

final readonly class UnitedKingdomInvoiceProfile implements InvoiceCountryProfile, TenantSuppliedTaxRates
{
    public const string FLAG = 'invoicing-uk.profile';

    public const string VERSION = '1.0.0';

    public const string COUNTRY = 'GB';

    public const string CURRENCY = 'GBP';

    public const string FLAG_DISABLED = 'profile_flag_disabled';

    public const string TAX_NAME_PATTERN = '/^[a-z][a-z0-9_-]{0,31}$/';

    public const string POSTCODE_PATTERN = '/^[A-Z]{1,2}\d[A-Z\d]? ?\d[A-Z]{2}$/';

    public const string VAT_NUMBER_PATTERN = '/^(?:(?:GB|XI)?\d{9}(?:\d{3})?|GB(?:GD|HA)\d{3})$/';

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
        return ['zero'];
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
        return new PdfTemplate('uk.invoice', '1.0.0', [
            'title' => 'invoicing-uk::pdf.labels.title',
            'title_storno' => 'invoicing-uk::pdf.labels.title_storno',
            'title_modification' => 'invoicing-uk::pdf.labels.title_modification',
            'number' => 'invoicing-uk::pdf.labels.number',
            'tax_number' => 'invoicing-uk::pdf.labels.tax_number',
            'fulfillment_date' => 'invoicing-uk::pdf.labels.fulfillment_date',
            'due_date' => 'invoicing-uk::pdf.labels.due_date',
            'payment_method' => 'invoicing-uk::pdf.labels.payment_method',
            'unit_price' => 'invoicing-uk::pdf.labels.unit_price',
            'net' => 'invoicing-uk::pdf.labels.net',
            'vat_rate' => 'invoicing-uk::pdf.labels.vat_rate',
            'vat' => 'invoicing-uk::pdf.labels.vat',
            'gross' => 'invoicing-uk::pdf.labels.gross',
            'vat_summary' => 'invoicing-uk::pdf.labels.vat_summary',
            'tax_name' => 'invoicing-uk::pdf.labels.tax_name',
            'appearance_electronic' => 'invoicing-uk::pdf.labels.appearance_electronic',
            'appearance_paper' => 'invoicing-uk::pdf.labels.appearance_paper',
        ]);
    }

    public function readiness(int $tenantId): array
    {
        if ($this->features->active(self::FLAG, new FeatureContext($tenantId))) {
            return [];
        }

        return [new ReadinessIssue(self::FLAG_DISABLED, 'invoicing-uk::readiness.profile_flag_disabled')];
    }

    public function reporter(): ?TaxAuthorityReporter
    {
        return null;
    }

    public function disclosure(): CountryDisclosure
    {
        return new CountryDisclosure(
            [
                'invoicing-uk::disclosure.performs.document',
                'invoicing-uk::disclosure.performs.mandatory_fields',
                'invoicing-uk::disclosure.performs.tenant_vat_rates',
            ],
            [
                'invoicing-uk::disclosure.does_not_perform.reporting',
                'invoicing-uk::disclosure.does_not_perform.tax_calculation',
                'invoicing-uk::disclosure.does_not_perform.tax_obligations',
            ],
            ['invoicing-uk::disclosure.notices.confirmation_pending'],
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
            'postal_code' => $seller->postalCode,
        ];

        foreach ($required as $field => $value) {
            if (trim($value) === '') {
                $violations[] = new ProfileViolation('seller.'.$field, 'required');
            }
        }

        if (trim($seller->postalCode) !== '' && preg_match(self::POSTCODE_PATTERN, strtoupper(trim($seller->postalCode))) !== 1) {
            $violations[] = new ProfileViolation('seller.postal_code', 'postcode_invalid');
        }

        if (trim((string) $seller->euVatNumber) !== '') {
            $violations[] = new ProfileViolation('seller.eu_vat_number', 'not_applicable');
        }

        return [...$violations, ...$this->vatNumberViolations($draft)];
    }

    /**
     * @return list<ProfileViolation>
     */
    private function vatNumberViolations(DocumentDraft $draft): array
    {
        $number = strtoupper((string) preg_replace('/\s+/', '', (string) $draft->seller->taxNumber));

        if ($number !== '') {
            return preg_match(self::VAT_NUMBER_PATTERN, $number) === 1 ? [] : [new ProfileViolation('seller.tax_number', 'vat_number_invalid')];
        }

        foreach ($draft->lines as $line) {
            if ($line->vatRateBasisPoints > 0) {
                return [new ProfileViolation('seller.tax_number', 'required_when_vat_charged')];
            }
        }

        return [];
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

        if (! $hasStreet || trim((string) $buyer->city) === '') {
            $violations[] = new ProfileViolation('buyer.address', 'required');
        }

        if ($buyer->countryCode === self::COUNTRY) {
            $postcode = strtoupper(trim((string) $buyer->postalCode));

            if ($postcode === '') {
                $violations[] = new ProfileViolation('buyer.address', 'required');
            } elseif (preg_match(self::POSTCODE_PATTERN, $postcode) !== 1) {
                $violations[] = new ProfileViolation('buyer.postal_code', 'postcode_invalid');
            }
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
