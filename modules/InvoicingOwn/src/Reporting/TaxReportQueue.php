<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Reporting;

use FountainTrade\Invoicing\Contracts\Country\CountryAssurance;
use FountainTrade\Invoicing\Contracts\Country\InvoiceCountryProfile;
use FountainTrade\Invoicing\Contracts\Country\TaxReportingState;
use FountainTrade\InvoicingOwn\Documents\OwnIssueRefused;
use FountainTrade\InvoicingOwn\Jobs\ProcessTaxReport;
use FountainTrade\InvoicingOwn\Models\OwnDocument;
use FountainTrade\InvoicingOwn\Models\OwnTaxReport;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

final readonly class TaxReportQueue
{
    public function __construct(private ReportingGate $gate) {}

    /**
     * @throws OwnIssueRefused
     */
    public function assertMayOpen(InvoiceCountryProfile $profile, ?int $actorId): void
    {
        if ($profile->assurance() === CountryAssurance::TaxAuthorityReporting) {
            $this->gate->assertMayQueue($actorId, $profile->countryCode());
        }
    }

    /**
     * @throws OwnIssueRefused
     */
    public function open(OwnDocument $document, InvoiceCountryProfile $profile, ?int $actorId): ?OwnTaxReport
    {
        if ($profile->assurance() !== CountryAssurance::TaxAuthorityReporting) {
            return null;
        }

        $this->gate->assertMayQueue($actorId, $profile->countryCode());

        $parent = $document->original_document_id === null
            ? null
            : OwnTaxReport::query()
                ->where('tenant_id', $document->tenant_id)
                ->where('document_id', $document->original_document_id)
                ->value('id');

        try {
            $report = DB::transaction(static fn (): OwnTaxReport => OwnTaxReport::query()->create([
                'tenant_id' => $document->tenant_id,
                'document_id' => $document->id,
                'country_code' => $profile->countryCode(),
                'status' => TaxReportingState::Pending,
                'due_at' => $document->issued_at,
                'next_attempt_at' => now(),
                'depends_on_report_id' => $parent,
            ]));
        } catch (UniqueConstraintViolationException) {
            return null;
        }

        ProcessTaxReport::dispatch($document->tenant_id, $report->id)->afterCommit();

        return $report;
    }
}
