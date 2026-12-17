<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Documents;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Tenancy\TenantTimezone;
use FountainTrade\Invoicing\Contracts\Country\CountryAssurance;
use FountainTrade\Invoicing\Contracts\Country\DocumentDraft;
use FountainTrade\Invoicing\Contracts\Country\InvoiceCountryProfile;
use FountainTrade\Invoicing\Contracts\Country\InvoiceCountryProfileRegistry;
use FountainTrade\Invoicing\Contracts\InvoiceData;
use FountainTrade\Invoicing\Contracts\InvoiceOperation;
use FountainTrade\Invoicing\Contracts\InvoiceType;
use FountainTrade\InvoicingOwn\Activation\OwnInvoicerActivation;
use FountainTrade\InvoicingOwn\Branding\BrandingManager;
use FountainTrade\InvoicingOwn\Models\OwnDocument;
use FountainTrade\InvoicingOwn\Pdf\PdfRenderer;
use FountainTrade\InvoicingOwn\Quota\OwnInvoiceQuota;
use FountainTrade\InvoicingOwn\Quota\OwnInvoiceQuotaExceeded;
use FountainTrade\InvoicingOwn\Quota\QuotaOutcome;
use FountainTrade\InvoicingOwn\Reporting\TaxReportQueue;

final readonly class IssueOwnDocument
{
    public const int MAX_LINES = 300;

    public function __construct(
        private OwnInvoicerActivation $activation,
        private OwnInvoiceQuota $quota,
        private OwnDocumentWriter $writer,
        private TenantTimezone $timezones,
        private AuditLog $audit,
        private BrandingManager $branding,
        private PdfRenderer $renderer,
        private InvoiceCountryProfileRegistry $profiles,
        private TaxReportQueue $reports,
    ) {}

    /**
     * @throws OwnIssueRefused
     * @throws OwnInvoiceQuotaExceeded
     */
    public function issue(InvoiceData $invoice, string $operationKey, ?InvoiceData $original = null): OwnDocument
    {
        if (count($invoice->lines) > self::MAX_LINES) {
            throw OwnIssueRefused::because('invalid_document', ['lines:too_many']);
        }

        $existing = OwnDocument::query()->where('operation_key', $operationKey)->first();

        if ($existing !== null) {
            if ($existing->invoice_id !== $invoice->id || $existing->tenant_id !== $invoice->tenantId) {
                throw OwnIssueRefused::because('operation_key_conflict');
            }

            return $existing;
        }

        $corrective = $invoice->type !== InvoiceType::Normal;

        if ($corrective !== ($original !== null)) {
            throw OwnIssueRefused::because('invalid_invoice_state');
        }

        $seller = $invoice->seller;
        $profile = $this->profileFor($invoice, $original);

        if ($seller === null || $profile === null || $profile->countryCode() !== strtoupper($seller->countryCode)) {
            throw OwnIssueRefused::because('invalid_invoice_state');
        }

        if ($profile->assurance() === CountryAssurance::TaxAuthorityReporting && $profile->reporter() === null) {
            throw OwnIssueRefused::because('tax_reporter_missing');
        }

        foreach ($profile->readiness($invoice->tenantId) as $issue) {
            if ($issue->code === OwnInvoicerActivation::PROFILE_DISABLED) {
                throw OwnIssueRefused::because('profile_not_enabled');
            }
        }

        $this->reports->assertMayOpen($profile, $invoice->actorId);

        $issuedAt = now()->toImmutable();
        $issueDate = CarbonImmutable::parse($issuedAt->setTimezone($this->timezones->forTenant($invoice->tenantId))->toDateString());

        if ($invoice->invoiceDate === null || $invoice->invoiceDate->toDateString() !== $issueDate->toDateString()) {
            throw OwnIssueRefused::because('invoice_date_must_be_today');
        }

        $violations = $this->amountViolations($invoice);

        $draft = DocumentDraft::fromInvoice($invoice);

        foreach ($profile->validate($draft) as $violation) {
            $violations[] = $violation->field.':'.$violation->code;
        }

        if ($violations !== []) {
            throw OwnIssueRefused::because('invalid_document', array_slice($violations, 0, 50));
        }

        $branding = $this->branding->current();
        $appearance = $draft->appearance ?? $branding->defaultAppearance;
        $input = new OwnDocumentInput(
            invoiceId: $invoice->id,
            operationKey: $operationKey,
            issueDate: $issueDate,
            issuedAt: $issuedAt,
            fulfillmentDate: $invoice->fulfillmentDate,
            dueDate: $invoice->dueDate,
            currencyCode: $invoice->currencyCode,
            netTotal: $invoice->netTotal,
            taxTotal: $invoice->vatTotal,
            grossTotal: $invoice->grossTotal,
            profileCountryCode: $profile->countryCode(),
            profileVersion: $profile->version(),
            numbering: $profile->numbering(),
            templateVersion: $profile->template()->version,
            renderer: $this->renderer->name(),
            rendererVersion: $this->renderer->version(),
            appearance: $appearance->value,
            body: OwnDocumentPayload::body($draft, $profile, $branding, $appearance),
            correction: $original === null ? null : new OwnCorrectionRequest($invoice->type, $original->id),
        );

        $outcome = $this->quota->admit($this->operation($invoice->type), function (QuotaOutcome $quota) use ($input, $invoice, $profile): OwnDocument|OwnIssueRefused {
            try {
                $document = $this->writer->write($input);
            } catch (OwnIssueRefused $refused) {
                return $refused;
            }

            if ($document->wasRecentlyCreated) {
                $this->reports->open($document, $profile, $invoice->actorId);
            }

            if ($document->wasRecentlyCreated && $document->original_document_id !== null) {
                $this->record('invoicing-own.document.'.$document->type.'_issued', $invoice, [
                    'document_number' => $document->document_number,
                    'original_document_id' => $document->original_document_id,
                    'modification_index' => $document->modification_index,
                ]);
            }

            if ($quota === QuotaOutcome::OverLimitWarning) {
                $this->record('invoicing-own.quota.over_limit', $invoice, ['document_number' => $document->document_number]);
            }

            return $document;
        });

        if ($outcome instanceof OwnIssueRefused) {
            if (in_array($outcome->reason, ['issue_date_before_last_issued', 'series_exhausted', 'series_year_mismatch'], true)) {
                $this->record('invoicing-own.issue.refused', $invoice, ['reason' => $outcome->reason]);
            }

            throw $outcome;
        }

        return $outcome;
    }

    private function profileFor(InvoiceData $invoice, ?InvoiceData $original): ?InvoiceCountryProfile
    {
        if ($original === null) {
            return $this->activation->sellerProfile();
        }

        if ($invoice->originalInvoiceId !== $original->id) {
            return null;
        }

        $document = OwnDocument::query()->where('invoice_id', $original->id)->first();

        if ($document === null) {
            throw OwnIssueRefused::because('original_document_not_found');
        }

        return $this->profiles->find($document->profile_country_code);
    }

    private function operation(InvoiceType $type): InvoiceOperation
    {
        return match ($type) {
            InvoiceType::Normal => InvoiceOperation::Issue,
            InvoiceType::Modification => InvoiceOperation::Modification,
            InvoiceType::Storno => InvoiceOperation::Storno,
        };
    }

    /**
     * @return list<string>
     */
    private function amountViolations(InvoiceData $invoice): array
    {
        $violations = [];

        if ($invoice->lines === []) {
            $violations[] = 'lines:required';
        }

        if (count($invoice->lines) > self::MAX_LINES) {
            $violations[] = 'lines:too_many';
        }

        $net = $vat = $gross = 0;

        foreach ($invoice->lines as $line) {
            if ($line->netTotal + $line->vatTotal !== $line->grossTotal) {
                $violations[] = 'line.'.$line->id.':amount_mismatch';
            }

            $net += $line->netTotal;
            $vat += $line->vatTotal;
            $gross += $line->grossTotal;
        }

        if ($net !== $invoice->netTotal || $vat !== $invoice->vatTotal || $gross !== $invoice->grossTotal) {
            $violations[] = 'totals:sum_mismatch';
        }

        return $violations;
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function record(string $action, InvoiceData $invoice, array $context): void
    {
        $this->audit->record(new AuditEntry(
            action: $action,
            tenantId: $invoice->tenantId,
            subjectType: 'invoicing_invoice',
            subjectId: $invoice->id,
            context: $context,
            occurredAt: now()->toImmutable(),
        ));
    }
}
