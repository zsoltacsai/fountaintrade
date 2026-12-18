<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Tests;

use Carbon\CarbonImmutable;
use FountainTrade\Invoicing\Contracts\Country\TaxReportingState;
use FountainTrade\InvoicingOwn\Contracts\OwnOperations;
use FountainTrade\InvoicingOwn\Tests\Concerns\ReportsToTaxAuthority;
use FountainTrade\InvoicingOwn\Tests\Fakes\ScriptedTaxAuthorityReporter;
use FountainTrade\InvoicingOwn\Tests\Fakes\StubCountryProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class OwnOperationsTest extends TestCase
{
    use RefreshDatabase;
    use ReportsToTaxAuthority;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2027-01-11 08:00:00'));
    }

    public function test_an_empty_installation_reports_zeroes(): void
    {
        $report = $this->operations()->report(24);

        $this->assertSame(0, $report->pending);
        $this->assertSame(0, $report->rejected);
        $this->assertSame(0, $report->halted);
        $this->assertNull($report->oldestPendingAgeSeconds);
        $this->assertSame([], $report->tenants);
        $this->assertSame(0, $report->pendingPdfs);
        $this->assertNull($report->oldestPendingPdfAgeSeconds);
        $this->assertSame(0, $report->issueToAccepted->samples);
        $this->assertNull($report->issueToAccepted->medianSeconds);
    }

    public function test_the_queue_rows_are_counted_per_tenant_and_by_state(): void
    {
        [$tenantA] = $this->reportingTenant();
        $this->issueInvoice($tenantA, 'op-a-1');
        $this->issueInvoice($tenantA, 'op-a-2');
        $this->issueInvoice($tenantA, 'op-a-3');
        $this->issueInvoice($tenantA, 'op-a-4');
        [$tenantB] = $this->readyTenant('FT', [new StubCountryProfile('HU', new ScriptedTaxAuthorityReporter)]);
        $this->issueInvoice($tenantB, 'op-b-1');

        $ids = DB::table('invoicing_own_tax_reports')->where('tenant_id', $tenantA)->orderBy('id')->pluck('id')->all();
        DB::table('invoicing_own_tax_reports')->where('id', $ids[1])->update(['status' => TaxReportingState::Rejected->value]);
        DB::table('invoicing_own_tax_reports')->where('id', $ids[2])->update(['status' => TaxReportingState::Halted->value]);
        DB::table('invoicing_own_tax_reports')->where('id', $ids[3])->update(['status' => TaxReportingState::Accepted->value, 'accepted_at' => now()]);

        $this->travel(90)->seconds();
        $report = $this->operations()->report(24);

        $this->assertSame(2, $report->pending);
        $this->assertSame(1, $report->rejected);
        $this->assertSame(1, $report->halted);
        $this->assertSame(90, $report->oldestPendingAgeSeconds);
        $this->assertCount(2, $report->tenants);

        $rows = [];

        foreach ($report->tenants as $row) {
            $rows[$row->tenantId] = $row;
        }

        $this->assertSame([1, 1, 1], [$rows[$tenantA]->pending, $rows[$tenantA]->rejected, $rows[$tenantA]->halted]);
        $this->assertSame([1, 0, 0], [$rows[$tenantB]->pending, $rows[$tenantB]->rejected, $rows[$tenantB]->halted]);
        $this->assertSame($tenantA, $report->tenants[0]->tenantId);
    }

    public function test_a_tenant_with_a_block_is_listed_even_without_queue_rows(): void
    {
        [$tenantId] = $this->reportingTenant();
        DB::table('invoicing_own_settings')->where('tenant_id', $tenantId)->update(['issuance_blocked_at' => now(), 'issuance_block_reason' => 'reporting_overdue']);

        $report = $this->operations()->report(24);

        $this->assertSame(1, $report->blockedTenants);
        $this->assertCount(1, $report->tenants);
        $this->assertTrue($report->tenants[0]->issuanceBlocked);
        $this->assertSame(0, $report->tenants[0]->pending);
    }

    public function test_the_issue_to_acceptance_time_is_summarised_within_the_window(): void
    {
        [$tenantId] = $this->reportingTenant();

        foreach ([10, 20, 30, 40] as $index => $seconds) {
            $this->issueInvoice($tenantId, 'op-time-'.$index);
            $report = DB::table('invoicing_own_tax_reports')->orderByDesc('id')->first();
            $issuedAt = CarbonImmutable::parse((string) DB::table('invoicing_own_documents')->where('id', $report->document_id)->value('issued_at'));
            DB::table('invoicing_own_tax_reports')->where('id', $report->id)->update([
                'status' => TaxReportingState::Accepted->value,
                'accepted_at' => $issuedAt->addSeconds($seconds),
            ]);
        }

        $summary = $this->operations()->report(24)->issueToAccepted;

        $this->assertSame(4, $summary->samples);
        $this->assertSame(20, $summary->medianSeconds);
        $this->assertSame(40, $summary->p95Seconds);

        $this->travel(25)->hours();

        $this->assertSame(0, $this->operations()->report(24)->issueToAccepted->samples);
    }

    public function test_documents_without_a_stored_pdf_are_pending_and_age(): void
    {
        [$tenantId] = $this->reportingTenant();
        $this->issueInvoice($tenantId, 'op-pdf-1');
        $this->insertRawDocument($tenantId, $this->openSeriesRow()->id, 500);
        $this->travel(120)->seconds();

        $report = $this->operations()->report(24);

        $this->assertSame(1, $report->pendingPdfs);
        $this->assertSame(120, $report->oldestPendingPdfAgeSeconds);
        $this->assertSame(1, $report->pdfCompletion->samples);

        DB::table('invoicing_own_document_files')->insert([
            'tenant_id' => $tenantId,
            'document_id' => (int) DB::table('invoicing_own_documents')->where('sequence_number', 500)->value('id'),
            'sha256' => str_repeat('a', 64),
            'sha3_512' => str_repeat('b', 128),
            'bytes' => 10,
            'rendered_at' => now(),
            'renderer' => 'test',
            'renderer_version' => '1',
            'created_at' => now(),
        ]);

        $after = $this->operations()->report(24);

        $this->assertSame(0, $after->pendingPdfs);
        $this->assertNull($after->oldestPendingPdfAgeSeconds);
        $this->assertSame(2, $after->pdfCompletion->samples);
        $this->assertSame(120, $after->pdfCompletion->p95Seconds);
    }

    private function operations(): OwnOperations
    {
        return $this->app->make(OwnOperations::class);
    }
}
