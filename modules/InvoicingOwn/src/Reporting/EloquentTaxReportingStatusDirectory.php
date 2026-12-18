<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Reporting;

use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Invoicing\Contracts\Country\TaxReportingStatus;
use FountainTrade\Invoicing\Contracts\Country\TaxReportingStatusDirectory;
use FountainTrade\InvoicingOwn\Models\OwnTaxReport;

final readonly class EloquentTaxReportingStatusDirectory implements TaxReportingStatusDirectory
{
    public function __construct(private TenantContext $tenants) {}

    public function forInvoice(int $invoiceId): ?TaxReportingStatus
    {
        return $this->forInvoices([$invoiceId])[$invoiceId] ?? null;
    }

    public function forInvoices(array $invoiceIds): array
    {
        $tenantId = (int) $this->tenants->currentTenantId();
        $invoiceIds = array_values(array_unique($invoiceIds));

        if ($tenantId < 1 || $invoiceIds === []) {
            return [];
        }

        $statuses = [];

        $rows = OwnTaxReport::query()
            ->join('invoicing_own_documents as d', 'd.id', '=', 'invoicing_own_tax_reports.document_id')
            ->where('invoicing_own_tax_reports.tenant_id', $tenantId)
            ->where('d.tenant_id', $tenantId)
            ->whereIn('d.invoice_id', $invoiceIds)
            ->get(['invoicing_own_tax_reports.*', 'd.invoice_id as joined_invoice_id']);

        foreach ($rows as $report) {
            $invoiceId = (int) $report->getAttribute('joined_invoice_id');
            $statuses[$invoiceId] = new TaxReportingStatus(
                invoiceId: $invoiceId,
                countryCode: $report->country_code,
                state: $report->status,
                attempts: $report->attempts,
                dueAt: $report->due_at,
                firstSentAt: $report->first_sent_at,
                acceptedAt: $report->accepted_at,
                lastOutcomeCode: $report->last_outcome_code,
                externalReference: $report->external_reference,
                retryable: TaxReportRetries::mayRetry($report),
            );
        }

        return $statuses;
    }
}
