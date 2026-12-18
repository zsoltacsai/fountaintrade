<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Profile;

use Closure;
use FountainTrade\Core\Contracts\Features\FeatureContext;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Invoicing\Contracts\BuyerTaxpayerStatus;
use FountainTrade\Invoicing\Contracts\Country\CountryAssurance;
use FountainTrade\Invoicing\Contracts\Country\CountryDisclosure;
use FountainTrade\Invoicing\Contracts\Country\DocumentDraft;
use FountainTrade\Invoicing\Contracts\Country\InvoiceCountryProfile;
use FountainTrade\Invoicing\Contracts\Country\IssuedDocumentData;
use FountainTrade\Invoicing\Contracts\Country\LegalText;
use FountainTrade\Invoicing\Contracts\Country\NumberingRules;
use FountainTrade\Invoicing\Contracts\Country\PdfTemplate;
use FountainTrade\Invoicing\Contracts\Country\ProfileViolation;
use FountainTrade\Invoicing\Contracts\Country\ReadinessIssue;
use FountainTrade\Invoicing\Contracts\Country\TaxAuditDataSource;
use FountainTrade\Invoicing\Contracts\Country\TaxAuditDocumentUnbuildable;
use FountainTrade\Invoicing\Contracts\Country\TaxAuthorityReporter;
use FountainTrade\Invoicing\Contracts\InvoiceLineData;
use FountainTrade\Invoicing\Contracts\InvoiceType;
use FountainTrade\InvoicingHu\ExchangeRates\HungarianExchangeRateResolver;
use FountainTrade\InvoicingHu\Nav\Xml\InvoiceDataBuilder;
use FountainTrade\InvoicingHu\Nav\Xml\InvoiceDataUnbuildable;

final readonly class HungarianInvoiceProfile implements InvoiceCountryProfile, TaxAuditDataSource
{
    public const string FLAG = 'invoicing-hu.profile';

    public const string VERSION = '1.0.0';

    public const string COUNTRY = 'HU';

    public const string CURRENCY = 'HUF';

    public const string EXEMPT_SELLER_STATUS = 'vat_exempt';

    public const string EXEMPT_CODE = 'aam';

    public const string FLAG_DISABLED = 'profile_flag_disabled';

    public const string REPORTING_UNAVAILABLE = 'reporting_not_available';

    private const array LANGUAGES = ['hu', 'en'];

    private const array SELLER_VAT_STATUSES = ['general', self::EXEMPT_SELLER_STATUS];

    private const array RATES = [
        'standard' => 2700,
        'reduced_1' => 1800,
        'reduced_2' => 500,
        self::EXEMPT_CODE => 0,
    ];

    public function __construct(private FeatureFlags $features, private ?Closure $reporter = null, private ?Closure $foreign = null) {}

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
        return CountryAssurance::TaxAuthorityReporting;
    }

    public function currencies(): array
    {
        return $this->foreign === null ? [self::CURRENCY] : [self::CURRENCY, ...HungarianExchangeRateResolver::currencies()];
    }

    public function languages(): array
    {
        return self::LANGUAGES;
    }

    public function taxCurrency(): string
    {
        return self::CURRENCY;
    }

    public function numbering(): NumberingRules
    {
        return new NumberingRules(true, '/^[A-Za-z0-9\/.-]+$/', 50, true);
    }

    public function vatCodes(): array
    {
        return array_keys(self::RATES);
    }

    public function validate(DocumentDraft $draft): array
    {
        return $this->violations($draft, true);
    }

    /**
     * @return list<ProfileViolation>
     */
    public function validateIssued(DocumentDraft $draft): array
    {
        return $this->violations($draft, false);
    }

    /**
     * @return list<ProfileViolation>
     */
    private function violations(DocumentDraft $draft, bool $live): array
    {
        return [
            ...$this->documentViolations($draft, $live),
            ...$this->sellerViolations($draft),
            ...$this->buyerViolations($draft),
            ...$this->lineViolations($draft),
        ];
    }

    public function legalTexts(DocumentDraft $draft): array
    {
        if ($draft->seller->vatStatus !== self::EXEMPT_SELLER_STATUS) {
            return [];
        }

        return [new LegalText('invoicing-hu::legal.subject_exempt', [], 'Áfa tv. 187–196. §')];
    }

    public function template(): PdfTemplate
    {
        return new PdfTemplate('hu.invoice', '1.1.0', [
            'title' => 'invoicing-hu::pdf.labels.title',
            'number' => 'invoicing-hu::pdf.labels.number',
            'tax_number' => 'invoicing-hu::pdf.labels.tax_number',
            'fulfillment_date' => 'invoicing-hu::pdf.labels.fulfillment_date',
            'due_date' => 'invoicing-hu::pdf.labels.due_date',
            'payment_method' => 'invoicing-hu::pdf.labels.payment_method',
            'unit' => 'invoicing-hu::pdf.labels.unit',
            'vat_rate' => 'invoicing-hu::pdf.labels.vat_rate',
            'exchange_rate' => 'invoicing-hu::pdf.labels.exchange_rate',
            'vat_in_tax_currency' => 'invoicing-hu::pdf.labels.vat_in_tax_currency',
            'vat_total_in_tax_currency' => 'invoicing-hu::pdf.labels.vat_total_in_tax_currency',
        ]);
    }

    public function readiness(int $tenantId): array
    {
        $issues = [];

        if (! $this->features->active(self::FLAG, new FeatureContext($tenantId))) {
            $issues[] = new ReadinessIssue(self::FLAG_DISABLED, 'invoicing-hu::readiness.profile_flag_disabled');
        }

        $issues[] = new ReadinessIssue(self::REPORTING_UNAVAILABLE, 'invoicing-hu::readiness.reporting_not_available');

        return $issues;
    }

    public function auditXml(IssuedDocumentData $document, bool $includePrivateBuyerData): string
    {
        $builder = new InvoiceDataBuilder($this);

        try {
            if ($document->document->type === InvoiceType::Normal) {
                return $builder->build($document->document, $document->documentNumber, $includePrivateBuyerData);
            }

            if ($document->correction === null || $document->originalDocumentNumber === null) {
                throw new TaxAuditDocumentUnbuildable(['correction: missing']);
            }

            return $builder->buildCorrection($document->document, $document->documentNumber, $document->originalDocumentNumber, $document->correction, $includePrivateBuyerData);
        } catch (InvoiceDataUnbuildable $unbuildable) {
            throw new TaxAuditDocumentUnbuildable($unbuildable->problems);
        }
    }

    public function reporter(): TaxAuthorityReporter
    {
        return $this->reporter === null ? new UnavailableTaxAuthorityReporter : ($this->reporter)();
    }

    public function disclosure(): CountryDisclosure
    {
        return new CountryDisclosure(
            [
                'invoicing-hu::disclosure.performs.scope_check',
                'invoicing-hu::disclosure.performs.mandatory_content',
                'invoicing-hu::disclosure.performs.legal_texts',
            ],
            [
                'invoicing-hu::disclosure.does_not_perform.reporting',
                'invoicing-hu::disclosure.does_not_perform.out_of_scope',
                'invoicing-hu::disclosure.does_not_perform.accounting_advice',
            ],
        );
    }

    /**
     * @return list<ProfileViolation>
     */
    private function documentViolations(DocumentDraft $draft, bool $live): array
    {
        $violations = [];

        if ($draft->currencyCode !== self::CURRENCY) {
            $violations = [...$violations, ...$this->foreignCurrencyViolations($draft, $live)];
        } elseif ($draft->exchangeRate !== null) {
            $violations[] = new ProfileViolation('exchange_rate', 'not_allowed_for_tax_currency');
        }

        if ($draft->invoiceDate === null) {
            $violations[] = new ProfileViolation('invoice_date', 'required');
        }

        if ($draft->fulfillmentDate === null) {
            $violations[] = new ProfileViolation('fulfillment_date', 'required');
        }

        if ($draft->paymentMethod === null || trim($draft->paymentMethod) === '') {
            $violations[] = new ProfileViolation('payment_method', 'required');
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
    private function foreignCurrencyViolations(DocumentDraft $draft, bool $live): array
    {
        if ($this->foreign === null) {
            return [new ProfileViolation('currency_code', 'foreign_currency_not_supported')];
        }

        $rules = ($this->foreign)();

        return $live ? $rules->violations($draft) : $rules->structuralViolations($draft);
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

        if (trim($seller->legalName) === '') {
            $violations[] = new ProfileViolation('seller.legal_name', 'required');
        }

        foreach (['postal_code' => $seller->postalCode, 'city' => $seller->city, 'street_name' => $seller->streetName] as $field => $value) {
            if (trim($value) === '') {
                $violations[] = new ProfileViolation('seller.'.$field, 'required');
            }
        }

        $failure = $seller->taxNumber === null || trim($seller->taxNumber) === '' ? 'required' : HungarianTaxNumber::failure($seller->taxNumber);

        if ($failure !== null) {
            $violations[] = new ProfileViolation('seller.tax_number', $failure);
        }

        if (! in_array($seller->vatStatus, self::SELLER_VAT_STATUSES, true)) {
            $violations[] = new ProfileViolation('seller.vat_status', 'vat_status_not_supported');
        }

        if ($seller->groupTaxNumber !== null && trim($seller->groupTaxNumber) !== '') {
            $violations[] = new ProfileViolation('seller.group_tax_number', 'group_taxpayer_not_supported');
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

        if ($buyer->countryCode !== self::COUNTRY) {
            $violations[] = new ProfileViolation('buyer.country_code', 'foreign_buyer_not_supported');
        }

        if ($buyer->euVatNumber !== null && trim($buyer->euVatNumber) !== '') {
            $violations[] = new ProfileViolation('buyer.eu_vat_number', 'community_buyer_not_supported');
        }

        if ($buyer->taxpayerStatus === null) {
            $violations[] = new ProfileViolation('buyer.taxpayer_status', 'required');
        } elseif ($buyer->taxpayerStatus === BuyerTaxpayerStatus::Other) {
            $violations[] = new ProfileViolation('buyer.taxpayer_status', 'buyer_status_not_supported');
        }

        if ($buyer->taxpayerStatus === BuyerTaxpayerStatus::DomesticTaxpayer) {
            $failure = $buyer->taxNumber === null || trim($buyer->taxNumber) === '' ? 'required_for_domestic_taxpayer' : HungarianTaxNumber::failure($buyer->taxNumber);

            if ($failure !== null) {
                $violations[] = new ProfileViolation('buyer.tax_number', $failure);
            }
        }

        $hasStreet = trim((string) $buyer->addressLine) !== '' || trim((string) $buyer->street) !== '';

        if (trim((string) $buyer->postalCode) === '' || trim((string) $buyer->city) === '' || ! $hasStreet) {
            $violations[] = new ProfileViolation('buyer.address', 'required');
        }

        return $violations;
    }

    /**
     * @return list<ProfileViolation>
     */
    private function lineViolations(DocumentDraft $draft): array
    {
        $exemptSeller = $draft->seller->vatStatus === self::EXEMPT_SELLER_STATUS;
        $violations = [];

        foreach ($draft->lines as $index => $line) {
            $prefix = 'lines.'.($index + 1);

            foreach ($this->lineProblems($line, $exemptSeller) as $field => $code) {
                $violations[] = new ProfileViolation($prefix.'.'.$field, $code);
            }
        }

        return $violations;
    }

    /**
     * @return array<string, string>
     */
    private function lineProblems(InvoiceLineData $line, bool $exemptSeller): array
    {
        $problems = [];

        if (trim($line->description) === '') {
            $problems['description'] = 'required';
        }

        if ($line->unit === null || trim($line->unit) === '') {
            $problems['unit'] = 'required';
        }

        $code = $line->vatRateCode;

        if ($code === null || $code === '') {
            $problems['vat_rate_code'] = 'required';

            return $problems;
        }

        if (! array_key_exists($code, self::RATES)) {
            $problems['vat_rate_code'] = 'vat_code_not_supported';

            return $problems;
        }

        if (self::RATES[$code] !== $line->vatRateBasisPoints) {
            $problems['vat_rate'] = 'vat_rate_mismatch';
        }

        if ($exemptSeller && $code !== self::EXEMPT_CODE) {
            $problems['vat_rate_code'] = 'exempt_seller_requires_exempt_code';
        }

        if (! $exemptSeller && $code === self::EXEMPT_CODE) {
            $problems['vat_rate_code'] = 'exempt_code_requires_exempt_seller';
        }

        if ($code === self::EXEMPT_CODE && $line->vatTotal !== 0) {
            $problems['vat_total'] = 'exempt_line_has_vat';
        }

        return $problems;
    }
}
