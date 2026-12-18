<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Reporting;

use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Invoicing\Contracts\Country\InvoiceCountryProfileRegistry;
use FountainTrade\Invoicing\Contracts\Country\SupersedesRejectedReports;
use FountainTrade\Invoicing\Contracts\Country\TaxReportingState;
use FountainTrade\InvoicingOwn\Jobs\ProcessTaxReport;
use FountainTrade\InvoicingOwn\Models\OwnDocument;
use FountainTrade\InvoicingOwn\Models\OwnTaxReport;
use FountainTrade\InvoicingOwn\Providers\OwnIssuanceGate;
use Illuminate\Support\Facades\DB;

final readonly class TaxReportRetries
{
    public function __construct(
        private TenantContext $tenants,
        private OwnIssuanceGate $gate,
        private InvoiceCountryProfileRegistry $profiles,
        private HaltedTaxReports $halted,
        private AuditLog $audit,
    ) {}

    public static function limit(): int
    {
        return max(1, (int) config('invoicing-own.reporting.manual_retry_limit', 5));
    }

    public static function cooldownSeconds(): int
    {
        return max(0, (int) config('invoicing-own.reporting.manual_retry_cooldown_seconds', 300));
    }

    public static function mayRetry(OwnTaxReport $report): bool
    {
        return in_array($report->status, [TaxReportingState::Rejected, TaxReportingState::Halted], true)
            && $report->resubmissions < self::limit();
    }

    /**
     * @throws TaxReportRetryRefused
     */
    public function retryForInvoice(int $invoiceId, int $actorId): OwnTaxReport
    {
        $tenantId = (int) $this->tenants->currentTenantId();

        if ($tenantId < 1) {
            throw TaxReportRetryRefused::because('not_found');
        }

        $documentId = OwnDocument::query()->where('tenant_id', $tenantId)->where('invoice_id', $invoiceId)->value('id');
        $reportId = $documentId === null ? null : OwnTaxReport::query()->where('tenant_id', $tenantId)->where('document_id', $documentId)->value('id');

        if ($reportId === null) {
            throw TaxReportRetryRefused::because('not_found');
        }

        return $this->retry($tenantId, (int) $reportId, $actorId);
    }

    /**
     * @throws TaxReportRetryRefused
     */
    public function retry(int $tenantId, int $reportId, int $actorId): OwnTaxReport
    {
        if (! $this->gate->actorMayIssue($actorId)) {
            throw TaxReportRetryRefused::because('not_authorized');
        }

        $outcome = DB::transaction(function () use ($tenantId, $reportId): array {
            DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->value('id');
            $report = OwnTaxReport::query()->where('tenant_id', $tenantId)->whereKey($reportId)->lockForUpdate()->first();

            if ($report === null) {
                throw TaxReportRetryRefused::because('not_found');
            }

            if (! in_array($report->status, [TaxReportingState::Rejected, TaxReportingState::Halted], true)) {
                throw TaxReportRetryRefused::because('not_retryable');
            }

            if ($report->resubmissions >= self::limit()) {
                throw TaxReportRetryRefused::because('retry_limit_reached');
            }

            if ($report->last_resubmitted_at !== null && $report->last_resubmitted_at->addSeconds(self::cooldownSeconds())->isFuture()) {
                throw TaxReportRetryRefused::because('retry_too_soon');
            }

            $previous = ['status' => $report->status->value, 'code' => $report->last_outcome_code];
            $document = OwnDocument::query()->where('tenant_id', $tenantId)->whereKey($report->document_id)->first();

            if ($report->status === TaxReportingState::Rejected) {
                $this->supersede($report, $document);
                $report->forceFill([
                    'status' => TaxReportingState::Pending,
                    'resume_status' => null,
                    'attempts' => 0,
                    'checks' => 0,
                    'last_attempt_at' => null,
                    'first_sent_at' => null,
                    'accepted_at' => null,
                    'external_reference' => null,
                    'message_codes' => null,
                    'next_attempt_at' => now(),
                ]);
            } else {
                $this->halted->release($tenantId, $report->id);
                $report->refresh();
            }

            $report->forceFill(['resubmissions' => $report->resubmissions + 1, 'last_resubmitted_at' => now()])->save();

            return [$report, $document?->document_number, $previous];
        }, attempts: 3);

        [$report, $number, $previous] = $outcome;

        $this->audit->record(new AuditEntry(
            action: 'invoicing-own.tax_report.retried',
            tenantId: $tenantId,
            actorId: $actorId,
            subjectType: 'invoicing_own_document',
            subjectId: $report->document_id,
            context: ['document_number' => $number, 'country' => $report->country_code, 'previous_status' => $previous['status'], 'previous_code' => $previous['code'], 'resubmissions' => $report->resubmissions, 'source' => 'tenant'],
            occurredAt: now()->toImmutable(),
        ));

        ProcessTaxReport::dispatch($tenantId, $report->id)->afterCommit();

        return $report;
    }

    private function supersede(OwnTaxReport $report, ?OwnDocument $document): void
    {
        $reporter = $this->profiles->find($report->country_code)?->reporter();

        if ($document !== null && $reporter instanceof SupersedesRejectedReports) {
            $reporter->supersedeRejected($report->tenant_id, $document->document_number);
        }
    }
}
