<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Tests\Fakes;

use FountainTrade\Invoicing\Contracts\Country\CountryAssurance;
use FountainTrade\Invoicing\Contracts\Country\CountryDisclosure;
use FountainTrade\Invoicing\Contracts\Country\DocumentDraft;
use FountainTrade\Invoicing\Contracts\Country\InvoiceCountryProfile;
use FountainTrade\Invoicing\Contracts\Country\IssuedDocumentData;
use FountainTrade\Invoicing\Contracts\Country\LegalText;
use FountainTrade\Invoicing\Contracts\Country\NumberingRules;
use FountainTrade\Invoicing\Contracts\Country\PdfTemplate;
use FountainTrade\Invoicing\Contracts\Country\ReadinessIssue;
use FountainTrade\Invoicing\Contracts\Country\TaxAuditDataSource;
use FountainTrade\Invoicing\Contracts\Country\TaxAuditDocumentUnbuildable;
use FountainTrade\Invoicing\Contracts\Country\TaxAuthorityReporter;

final readonly class StubCountryProfile implements InvoiceCountryProfile, TaxAuditDataSource
{
    public function __construct(private string $country = 'HU', private ?TaxAuthorityReporter $reporter = null, private bool $assuresReporting = false) {}

    public function countryCode(): string
    {
        return $this->country;
    }

    public function version(): string
    {
        return '1.0.0';
    }

    public function assurance(): CountryAssurance
    {
        return $this->reporter === null && ! $this->assuresReporting ? CountryAssurance::DocumentOnly : CountryAssurance::TaxAuthorityReporting;
    }

    public function currencies(): array
    {
        return ['HUF'];
    }

    public function languages(): array
    {
        return ['hu'];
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
        return ['standard'];
    }

    public function validate(DocumentDraft $draft): array
    {
        return [];
    }

    public function legalTexts(DocumentDraft $draft): array
    {
        return [new LegalText('stub.legal.footer')];
    }

    public function template(): PdfTemplate
    {
        return new PdfTemplate('stub.invoice', '1.0.0', ['title' => 'stub.invoice.title']);
    }

    public function readiness(int $tenantId): array
    {
        return $tenantId > 0 ? [] : [new ReadinessIssue('tenant_missing', 'stub.readiness.tenant_missing')];
    }

    public function auditXml(IssuedDocumentData $document, bool $includePrivateBuyerData): string
    {
        if ($document->documentNumber === 'UNBUILDABLE') {
            throw new TaxAuditDocumentUnbuildable(['stub: unbuildable']);
        }

        return '<InvoiceData><invoiceNumber>'.$document->documentNumber.'</invoiceNumber><buyer>'.($includePrivateBuyerData ? $document->document->buyer->name : '').'</buyer></InvoiceData>';
    }

    public function reporter(): ?TaxAuthorityReporter
    {
        return $this->reporter;
    }

    public function disclosure(): CountryDisclosure
    {
        return new CountryDisclosure(['stub.disclosure.issues'], ['stub.disclosure.no_reporting']);
    }
}
