<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Tests;

use App\Models\User;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Invoicing\Contracts\Country\TaxReportingState;
use FountainTrade\InvoicingOwn\Documents\IssueOwnDocument;
use FountainTrade\InvoicingOwn\Documents\OwnIssueRefused;
use FountainTrade\InvoicingOwn\Jobs\ProcessTaxReport;
use FountainTrade\InvoicingOwn\Models\OwnDocument;
use FountainTrade\InvoicingOwn\Models\OwnTaxReport;
use FountainTrade\InvoicingOwn\Providers\OwnIssuanceGate;
use FountainTrade\InvoicingOwn\Reporting\DueTaxReports;
use FountainTrade\InvoicingOwn\Reporting\ReportedDocuments;
use FountainTrade\InvoicingOwn\Reporting\TaxReportQueue;
use FountainTrade\InvoicingOwn\Reporting\UnreadableDocument;
use FountainTrade\InvoicingOwn\Tests\Concerns\ReportsToTaxAuthority;
use FountainTrade\InvoicingOwn\Tests\Fakes\StubCountryProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

final class OwnTaxReportGuardsTest extends TestCase
{
    use RefreshDatabase;
    use ReportsToTaxAuthority;

    public function test_a_report_pointing_at_the_document_of_another_tenant_is_rejected_without_reading_it(): void
    {
        [$tenantA, $reporter] = $this->reportingTenant();
        $this->issueInvoice($tenantA, 'guard-doc-a');
        $foreignDocumentId = (int) OwnDocument::query()->value('id');
        OwnTaxReport::query()->delete();
        [$tenantB] = $this->readyTenant('FT', [new StubCountryProfile('HU', $reporter)]);
        $report = OwnTaxReport::query()->create([
            'document_id' => $foreignDocumentId,
            'country_code' => 'HU',
            'status' => TaxReportingState::Pending,
            'due_at' => now(),
            'next_attempt_at' => now(),
        ]);
        $this->assertSame($tenantB, $report->tenant_id);

        $report = $this->processReport($report);

        $this->assertSame(TaxReportingState::Rejected, $report->status);
        $this->assertSame('document_missing', $report->last_outcome_code);
        $this->assertSame([], $reporter->submitted);
    }

    public function test_the_document_reader_never_returns_the_file_or_the_original_of_another_tenant(): void
    {
        [$tenantA, $reporter] = $this->reportingTenant();
        $this->issueInvoice($tenantA, 'guard-read-a');
        $foreignId = (int) OwnDocument::query()->value('id');
        [$tenantB] = $this->readyTenant('FT', [new StubCountryProfile('HU', $reporter)]);
        $this->issueInvoice($tenantB, 'guard-read-b');
        $reader = $this->app->make(ReportedDocuments::class);

        $withForeignFile = OwnDocument::query()->withoutGlobalScopes()->findOrFail($foreignId);
        $withForeignFile->tenant_id = $tenantB;
        $this->assertNull($reader->for($withForeignFile));

        $withForeignOriginal = OwnDocument::query()->firstOrFail();
        $withForeignOriginal->original_document_id = $foreignId;
        $this->expectException(UnreadableDocument::class);
        $reader->for($withForeignOriginal);
    }

    public function test_a_dependency_on_the_report_of_another_tenant_never_counts_as_satisfied(): void
    {
        [$tenantA, $reporter] = $this->reportingTenant();
        $this->issueInvoice($tenantA, 'guard-dep-a');
        $foreign = $this->processReport($this->taxReport());
        $this->makeDue($foreign);
        $foreign = $this->processReport($foreign);
        $this->assertSame(TaxReportingState::Accepted, $foreign->status);
        [$tenantB] = $this->readyTenant('FT', [new StubCountryProfile('HU', $reporter)]);
        $this->issueInvoice($tenantB, 'guard-dep-b');
        $own = $this->taxReport();
        $own->forceFill(['depends_on_report_id' => $foreign->id])->save();

        $own = $this->processReport($own);

        $this->assertSame(TaxReportingState::Pending, $own->status);
        $this->assertCount(1, $reporter->submitted);
        $this->assertNotContains($own->id, array_column($this->app->make(DueTaxReports::class)->find(100), 'id'));
    }

    public function test_a_dependency_on_the_report_of_an_unrelated_document_never_counts_as_satisfied(): void
    {
        [$tenantId, $reporter] = $this->reportingTenant();
        $first = $this->issueInvoice($tenantId, 'guard-rel-1');
        $this->issueInvoice($tenantId, 'guard-rel-2');
        $this->issueStorno($tenantId, $first, 'guard-rel-storno');
        $unrelated = $this->processReport($this->taxReport(1));
        $this->makeDue($unrelated);
        $unrelated = $this->processReport($unrelated);
        $this->assertSame(TaxReportingState::Accepted, $unrelated->status);
        $storno = $this->taxReport(2);
        $storno->forceFill(['depends_on_report_id' => $unrelated->id])->save();

        $storno = $this->processReport($storno);

        $this->assertSame(TaxReportingState::Pending, $storno->status);
        $this->assertCount(1, $reporter->submitted);
    }

    public function test_opening_a_second_time_is_idempotent_and_queues_no_second_job(): void
    {
        [$tenantId, $reporter] = $this->reportingTenant();
        $this->issueInvoice($tenantId, 'guard-idem');
        $document = OwnDocument::query()->sole();
        Queue::fake();

        $second = $this->app->make(TaxReportQueue::class)->open($document, new StubCountryProfile('HU', $reporter), $this->issuingUsers[$tenantId]);

        $this->assertNull($second);
        $this->assertSame(1, OwnTaxReport::query()->count());
        Queue::assertNotPushed(ProcessTaxReport::class);
    }

    public function test_the_processor_pauses_every_report_of_a_tenant_whose_flag_is_off_and_resumes_when_it_is_back(): void
    {
        [$tenantId, $reporter] = $this->reportingTenant();
        $this->issueInvoice($tenantId, 'guard-flag');
        $report = $this->taxReport();
        $this->disableFeature('invoicing-own.provider');

        $report = $this->processReport($report);

        $this->assertSame(TaxReportingState::Pending, $report->status);
        $this->assertSame('feature_disabled', $report->last_outcome_code);
        $this->assertSame(0, $report->attempts);
        $this->assertSame([], $reporter->submitted);
        $this->assertTrue($report->next_attempt_at?->greaterThan(now()->addMinutes(10)) ?? false);

        $this->enableFeature('invoicing-own.provider');
        $this->makeDue($report);
        $report = $this->processReport($report);

        $this->assertSame(TaxReportingState::AwaitingResult, $report->status);
        $this->assertCount(1, $reporter->submitted);
    }

    public function test_the_processor_pauses_a_report_of_a_tenant_without_the_invoicing_package(): void
    {
        [$tenantId, $reporter] = $this->reportingTenant();
        $this->issueInvoice($tenantId, 'guard-package');
        $report = $this->taxReport();
        $entitlements = $this->app->make(Entitlements::class);
        $entitlements->disableModuleForTenant($tenantId, OwnIssuanceGate::MODULE);
        $entitlements->forget($tenantId);

        $report = $this->processReport($report);

        $this->assertSame('package_not_entitled', $report->last_outcome_code);
        $this->assertSame(TaxReportingState::Pending, $report->status);
        $this->assertSame([], $reporter->submitted);
    }

    public function test_queueing_a_report_needs_the_flag_the_package_and_the_issue_permission(): void
    {
        [$tenantId, $reporter] = $this->reportingTenant();
        $stranger = User::factory()->create();
        $issuer = $this->app->make(IssueOwnDocument::class);

        $this->disableFeature('invoicing-own.provider');
        $this->assertRefused('own_issuance_not_ready', fn () => $issuer->issue($this->invoiceData(id: $this->insertInvoiceRow($tenantId, 'guard-q-flag'), tenantId: $tenantId), 'guard-q-flag'));
        $this->enableFeature('invoicing-own.provider');

        $this->assertRefused('not_authorized', fn () => $issuer->issue($this->invoiceData(id: $this->insertInvoiceRow($tenantId, 'guard-q-actor'), tenantId: $tenantId, actorId: $stranger->id), 'guard-q-actor'));

        $entitlements = $this->app->make(Entitlements::class);
        $entitlements->disableModuleForTenant($tenantId, OwnIssuanceGate::MODULE);
        $entitlements->forget($tenantId);
        $this->assertRefused('package_not_entitled', fn () => $issuer->issue($this->invoiceData(id: $this->insertInvoiceRow($tenantId, 'guard-q-package'), tenantId: $tenantId), 'guard-q-package'));

        $this->assertSame(0, OwnDocument::query()->count());
        $this->assertSame(0, OwnTaxReport::query()->count());
        $this->assertSame(1, $this->openSeriesRow()->next_sequence);
        Queue::assertNotPushed(ProcessTaxReport::class);
        $this->assertSame([], $reporter->submitted);
    }

    public function test_the_queue_checks_the_gates_itself_before_it_opens_a_report(): void
    {
        [$tenantId, $reporter] = $this->reportingTenant();
        $this->issueInvoice($tenantId, 'guard-open');
        $document = OwnDocument::query()->sole();
        OwnTaxReport::query()->delete();
        $stranger = User::factory()->create();
        Queue::fake();

        try {
            $this->app->make(TaxReportQueue::class)->open($document, new StubCountryProfile('HU', $reporter), $stranger->id);
            $this->fail('The queue must refuse an actor without the issue permission.');
        } catch (OwnIssueRefused $refused) {
            $this->assertSame('not_authorized', $refused->reason);
        }

        $this->assertSame(0, OwnTaxReport::query()->count());
        Queue::assertNotPushed(ProcessTaxReport::class);
    }

    public function test_a_document_only_profile_needs_no_reporting_gate(): void
    {
        Queue::fake();
        [$tenantId] = $this->readyTenant();
        $stranger = User::factory()->create();

        $document = $this->app->make(IssueOwnDocument::class)->issue($this->invoiceData(id: $this->insertInvoiceRow($tenantId, 'guard-plain'), tenantId: $tenantId, actorId: $stranger->id), 'guard-plain');

        $this->assertNull($this->app->make(TaxReportQueue::class)->open($document, new StubCountryProfile('HU'), $stranger->id));
        $this->assertSame(0, OwnTaxReport::query()->count());
    }

    private function assertRefused(string $reason, callable $call): void
    {
        try {
            $call();
            $this->fail('The call must be refused with '.$reason.'.');
        } catch (OwnIssueRefused $refused) {
            $this->assertSame($reason, $refused->reason);
        }
    }
}
