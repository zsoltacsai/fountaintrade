<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Reporting;

use FountainTrade\Invoicing\Contracts\Country\CountryAssurance;
use FountainTrade\Invoicing\Contracts\Country\InvoiceCountryProfile;
use FountainTrade\Invoicing\Contracts\Country\TaxReportingState;
use FountainTrade\InvoicingOwn\Jobs\ProcessTaxReport;
use FountainTrade\InvoicingOwn\Models\OwnDocument;
use FountainTrade\InvoicingOwn\Models\OwnTaxReport;

final readonly class TaxReportQueue
{
    public function open(OwnDocument $document, InvoiceCountryProfile $profile): ?OwnTaxReport
    {
        if ($profile->assurance() !== CountryAssurance::TaxAuthorityReporting) {
            return null;
        }

        $parent = $document->original_document_id === null
            ? null
            : OwnTaxReport::query()->where('document_id', $document->original_document_id)->value('id');

        $report = OwnTaxReport::query()->firstOrCreate(
            ['document_id' => $document->id],
            [
                'country_code' => $profile->countryCode(),
                'status' => TaxReportingState::Pending,
                'due_at' => $document->issued_at,
                'next_attempt_at' => now(),
                'depends_on_report_id' => $parent,
            ],
        );

        if ($report->wasRecentlyCreated) {
            ProcessTaxReport::dispatch($document->tenant_id, $report->id)->afterCommit();
        }

        return $report;
    }
}
