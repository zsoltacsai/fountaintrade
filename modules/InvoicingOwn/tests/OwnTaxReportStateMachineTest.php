<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Tests;

use Carbon\CarbonImmutable;
use FountainTrade\Invoicing\Contracts\Country\InvoiceCountryProfileRegistry;
use FountainTrade\Invoicing\Contracts\Country\TaxReportingState;
use FountainTrade\Invoicing\Contracts\Country\TaxReportOutcomeKind;
use FountainTrade\Invoicing\Contracts\InvoicePdfStore;
use FountainTrade\Invoicing\Events\NavTechnicalUserCredentialsChanged;
use FountainTrade\InvoicingOwn\Models\OwnDocumentFile;
use FountainTrade\InvoicingOwn\Models\OwnTaxReport;
use FountainTrade\InvoicingOwn\Pdf\OwnDocumentPdf;
use FountainTrade\InvoicingOwn\Reporting\DueTaxReports;
use FountainTrade\InvoicingOwn\Reporting\TaxReportProcessor;
use FountainTrade\InvoicingOwn\Tests\Concerns\ReportsToTaxAuthority;
use FountainTrade\InvoicingOwn\Tests\Fakes\FlakyPdfStore;
use FountainTrade\InvoicingOwn\Tests\Fakes\StaticCountryProfileRegistry;
use FountainTrade\InvoicingOwn\Tests\Fakes\StubCountryProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

final class OwnTaxReportStateMachineTest extends TestCase
{
    use RefreshDatabase;
    use ReportsToTaxAuthority;

    public function test_a_submitted_report_waits_for_the_result_and_the_accepted_outcome_is_final_and_audited(): void
    {
        [$tenantId, $reporter] = $this->reportingTenant();
        $this->issueInvoice($tenantId, 'sm-accepted');
        $report = $this->taxReport();
        $this->assertSame(TaxReportingState::Pending, $report->status);

        $report = $this->processReport($report);

        $this->assertSame(TaxReportingState::AwaitingResult, $report->status);
        $this->assertSame(1, $report->attempts);
        $this->assertNotNull($report->first_sent_at);
        $this->assertStringStartsWith('ref-FT-', (string) $report->external_reference);
        $this->assertCount(1, $reporter->submitted);

        $this->makeDue($report);
        $report = $this->processReport($report);

        $this->assertSame(TaxReportingState::Accepted, $report->status);
        $this->assertNotNull($report->accepted_at);
        $this->assertNull($report->next_attempt_at);
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'invoicing-own.tax_report.accepted')->where('tenant_id', $tenantId)->count());

        $this->makeDue($report);
        $this->processReport($report);
        $this->assertSame(1, $reporter->checks);
        $this->assertCount(1, $reporter->submitted);
    }

    public function test_accepted_with_warnings_keeps_the_sanitised_message_codes_and_is_audited(): void
    {
        [$tenantId, $reporter] = $this->reportingTenant();
        $reporter->willReturn(TaxReportOutcomeKind::AcceptedWithWarnings, 'OK', ['WARN_1', 'WARN_1', 'not a code <b>']);
        $this->issueInvoice($tenantId, 'sm-warnings');
        $report = $this->processReport($this->taxReport());
        $this->makeDue($report);

        $report = $this->processReport($report);

        $this->assertSame(TaxReportingState::AcceptedWithWarnings, $report->status);
        $this->assertSame(['WARN_1', 'unrecognised_code'], $report->message_codes);
        $this->assertNotNull($report->accepted_at);
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'invoicing-own.tax_report.accepted_with_warnings')->count());
    }

    public function test_a_rejected_outcome_is_final_has_no_acceptance_time_and_is_audited(): void
    {
        [$tenantId, $reporter] = $this->reportingTenant();
        $reporter->willReturn(TaxReportOutcomeKind::Rejected, 'INVALID_REQUEST', ['E_1']);
        $this->issueInvoice($tenantId, 'sm-rejected');
        $report = $this->processReport($this->taxReport());
        $this->makeDue($report);

        $report = $this->processReport($report);

        $this->assertSame(TaxReportingState::Rejected, $report->status);
        $this->assertSame('INVALID_REQUEST', $report->last_outcome_code);
        $this->assertSame(['E_1'], $report->message_codes);
        $this->assertNull($report->accepted_at);
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'invoicing-own.tax_report.rejected')->count());

        $this->makeDue($report);
        $this->processReport($report);
        $this->assertSame(1, $reporter->checks);
    }

    public function test_a_retry_later_outcome_keeps_waiting_with_a_growing_delay(): void
    {
        [$tenantId, $reporter] = $this->reportingTenant();
        $reporter->willReturn(TaxReportOutcomeKind::RetryLater, 'PROCESSING')->willReturn(TaxReportOutcomeKind::RetryLater, 'PROCESSING')->willReturn(TaxReportOutcomeKind::RetryLater, 'PROCESSING')->willReturn(TaxReportOutcomeKind::RetryLater, 'PROCESSING')->willReturn(TaxReportOutcomeKind::RetryLater, 'PROCESSING');
        $this->issueInvoice($tenantId, 'sm-retry');
        $report = $this->processReport($this->taxReport());
        $delays = [];

        for ($check = 1; $check <= 5; $check++) {
            $this->makeDue($report);
            $before = now();
            $report = $this->processReport($report);
            $this->assertSame(TaxReportingState::AwaitingResult, $report->status);
            $this->assertSame($check, $report->checks);
            $this->assertSame('PROCESSING', $report->last_outcome_code);
            $delays[] = (int) round($before->diffInSeconds($report->next_attempt_at, false));
        }

        $this->assertEqualsWithDelta([15, 60, 300, 900, 900], $delays, 3);
    }

    public function test_a_failing_check_is_treated_as_retry_later_and_never_as_a_final_outcome(): void
    {
        [$tenantId, $reporter] = $this->reportingTenant();
        $reporter->checkFailure = new RuntimeException('timeout');
        $this->issueInvoice($tenantId, 'sm-check-failure');
        $report = $this->processReport($this->taxReport());
        $this->makeDue($report);

        $report = $this->processReport($report);

        $this->assertSame(TaxReportingState::AwaitingResult, $report->status);
        $this->assertSame('check_failed', $report->last_outcome_code);
        $this->assertSame(1, $report->checks);
    }

    public function test_a_halted_outcome_stops_the_report_and_records_the_state_to_resume(): void
    {
        [$tenantId, $reporter] = $this->reportingTenant();
        $reporter->willReturn(TaxReportOutcomeKind::Halted, 'INVALID_SECURITY_USER');
        $this->issueInvoice($tenantId, 'sm-halted');
        $report = $this->processReport($this->taxReport());
        $this->makeDue($report);

        $report = $this->processReport($report);

        $this->assertSame(TaxReportingState::Halted, $report->status);
        $this->assertSame(TaxReportingState::AwaitingResult, $report->resume_status);
        $this->assertSame('INVALID_SECURITY_USER', $report->last_outcome_code);
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'invoicing-own.tax_report.halted')->count());

        $this->makeDue($report);
        $this->processReport($report);
        $this->assertSame(1, $reporter->checks);
    }

    public function test_unrecognised_codes_never_reach_the_database(): void
    {
        [$tenantId, $reporter] = $this->reportingTenant();
        $reporter->willReturn(TaxReportOutcomeKind::Rejected, "bad code\nwith lines and secret=abc");
        $this->issueInvoice($tenantId, 'sm-codes');
        $report = $this->processReport($this->taxReport());
        $this->makeDue($report);

        $report = $this->processReport($report);

        $this->assertSame('unrecognised_code', $report->last_outcome_code);
    }

    public function test_a_lost_submit_answer_is_unknown_and_the_job_does_not_send_the_report_again(): void
    {
        [$tenantId, $reporter] = $this->reportingTenant();
        $reporter->failSubmit();
        $this->issueInvoice($tenantId, 'sm-unknown');

        $report = $this->processReport($this->taxReport());

        $this->assertSame(TaxReportingState::Unknown, $report->status);
        $this->assertSame('submit_failed', $report->last_outcome_code);
        $this->assertSame(1, $report->attempts);
        $this->assertTrue($report->next_attempt_at?->greaterThan(now()->addMinutes(4)) ?? false);

        $report = $this->processReport($report);
        $report = $this->processReport($report);

        $this->assertCount(1, $reporter->submitted);
        $this->assertSame(0, $reporter->recoveries);
        $this->assertSame(TaxReportingState::Unknown, $report->status);
    }

    public function test_an_unknown_report_is_recovered_by_a_lookup_and_never_resubmitted_when_the_authority_has_it(): void
    {
        [$tenantId, $reporter] = $this->reportingTenant();
        $reporter->failSubmit();
        $reporter->recoverableReference = 'found-at-authority';
        $this->issueInvoice($tenantId, 'sm-recover-found');
        $report = $this->processReport($this->taxReport());
        $this->makeDue($report);

        $report = $this->processReport($report);

        $this->assertSame(1, $reporter->recoveries);
        $this->assertSame(TaxReportingState::AwaitingResult, $report->status);
        $this->assertSame('found-at-authority', $report->external_reference);
        $this->assertNotNull($report->first_sent_at);
        $this->assertCount(1, $reporter->submitted);
    }

    public function test_an_unknown_report_that_the_authority_does_not_know_is_submitted_again_only_after_the_lookup(): void
    {
        [$tenantId, $reporter] = $this->reportingTenant();
        $reporter->failSubmit();
        $this->issueInvoice($tenantId, 'sm-recover-missing');
        $report = $this->processReport($this->taxReport());
        $this->makeDue($report);

        $report = $this->processReport($report);

        $this->assertSame(1, $reporter->recoveries);
        $this->assertSame(TaxReportingState::Pending, $report->status);
        $this->assertSame('not_found_at_authority', $report->last_outcome_code);
        $this->assertCount(1, $reporter->submitted);
        $this->assertTrue($report->next_attempt_at?->greaterThan(now()->addSeconds(50)) ?? false);

        $reporter->submitFailure = null;
        $this->makeDue($report);
        $report = $this->processReport($report);

        $this->assertSame(TaxReportingState::AwaitingResult, $report->status);
        $this->assertSame(2, $report->attempts);
        $this->assertCount(2, $reporter->submitted);
    }

    public function test_a_failing_recovery_lookup_keeps_the_report_unknown(): void
    {
        [$tenantId, $reporter] = $this->reportingTenant();
        $reporter->failSubmit();
        $reporter->recoverFailure = new RuntimeException('lookup failed');
        $this->issueInvoice($tenantId, 'sm-recover-failure');
        $report = $this->processReport($this->taxReport());
        $this->makeDue($report);

        $report = $this->processReport($report);

        $this->assertSame(TaxReportingState::Unknown, $report->status);
        $this->assertSame('recover_failed', $report->last_outcome_code);
        $this->assertCount(1, $reporter->submitted);
    }

    public function test_a_stale_submitting_report_is_recovered_and_a_fresh_one_is_left_alone(): void
    {
        [$tenantId, $reporter] = $this->reportingTenant();
        $this->issueInvoice($tenantId, 'sm-stale');
        $report = $this->taxReport();
        DB::table('invoicing_own_tax_reports')->where('id', $report->id)->update([
            'status' => 'submitting', 'attempts' => 1, 'next_attempt_at' => null, 'last_attempt_at' => now(),
        ]);

        $report = $this->processReport($report);

        $this->assertSame(TaxReportingState::Submitting, $report->status);
        $this->assertSame([], $reporter->submitted);
        $this->assertSame(0, $reporter->recoveries);

        DB::table('invoicing_own_tax_reports')->where('id', $report->id)->update(['last_attempt_at' => now()->subMinutes(11)]);
        $report = $this->processReport($report);

        $this->assertSame(1, $reporter->recoveries);
        $this->assertSame([], $reporter->submitted);
        $this->assertSame(TaxReportingState::Pending, $report->status);
    }

    public function test_a_report_whose_pdf_cannot_be_completed_waits_and_does_not_count_an_attempt(): void
    {
        [$tenantId, $reporter] = $this->reportingTenant();
        $store = $this->app->make(InvoicePdfStore::class);
        $this->app->instance(InvoicePdfStore::class, new FlakyPdfStore($store, 100, false));
        $this->issueInvoice($tenantId, 'sm-pdf');
        $this->assertSame(0, OwnDocumentFile::query()->count());

        $report = $this->processReport($this->taxReport());

        $this->assertSame(TaxReportingState::RetryLater, $report->status);
        $this->assertSame('pdf_not_ready', $report->last_outcome_code);
        $this->assertSame(0, $report->attempts);
        $this->assertSame([], $reporter->submitted);

        $this->app->instance(InvoicePdfStore::class, $store);
        $this->app->forgetInstance(OwnDocumentPdf::class);
        $this->makeDue($report);
        $report = $this->processReport($report);

        $this->assertSame(TaxReportingState::AwaitingResult, $report->status);
        $this->assertSame(1, $report->attempts);
        $this->assertSame(1, OwnDocumentFile::query()->count());
        $this->assertCount(1, $reporter->submitted);
    }

    public function test_a_document_that_cannot_be_read_back_is_rejected_without_calling_the_authority(): void
    {
        [$tenantId, $reporter] = $this->reportingTenant();
        $this->insertRawDocument($tenantId, $this->openSeriesRow()->id, 1);
        $documentId = (int) DB::table('invoicing_own_documents')->value('id');
        DB::table('invoicing_own_document_files')->insert([
            'tenant_id' => $tenantId,
            'document_id' => $documentId,
            'sha256' => str_repeat('a', 64),
            'sha3_512' => str_repeat('b', 128),
            'bytes' => 10,
            'rendered_at' => now(),
            'renderer' => 'dompdf',
            'renderer_version' => '1',
            'created_at' => now(),
        ]);
        $report = OwnTaxReport::query()->create([
            'document_id' => $documentId,
            'country_code' => 'HU',
            'status' => TaxReportingState::Pending,
            'due_at' => now(),
            'next_attempt_at' => now(),
        ]);

        $report = $this->processReport($report);

        $this->assertSame(TaxReportingState::Rejected, $report->status);
        $this->assertSame('document_unreadable', $report->last_outcome_code);
        $this->assertSame([], $reporter->submitted);
    }

    public function test_a_country_without_a_reporter_defers_the_report_without_losing_it(): void
    {
        [$tenantId] = $this->reportingTenant();
        $this->issueInvoice($tenantId, 'sm-no-reporter');
        $this->app->instance(InvoiceCountryProfileRegistry::class, new StaticCountryProfileRegistry([new StubCountryProfile('HU')]));
        $report = $this->taxReport();

        $report = $this->processReport($report);

        $this->assertSame(TaxReportingState::RetryLater, $report->status);
        $this->assertSame('reporter_unavailable', $report->last_outcome_code);
        $this->assertSame(0, $report->attempts);
        $this->assertTrue($report->next_attempt_at?->greaterThan(now()->addMinutes(10)) ?? false);
    }

    public function test_a_report_is_not_sent_before_the_report_of_its_original_is_accepted(): void
    {
        [$tenantId, $reporter] = $this->reportingTenant();
        $original = $this->issueInvoice($tenantId, 'sm-dep-original');
        $this->issueStorno($tenantId, $original, 'sm-dep-storno');
        $parent = $this->taxReport(0);
        $child = $this->taxReport(1);
        $this->assertSame($parent->id, $child->depends_on_report_id);

        $child = $this->processReport($child);

        $this->assertSame(TaxReportingState::Pending, $child->status);
        $this->assertSame([], $reporter->submitted);
        $this->assertNotContains($child->id, array_column($this->dueRows(), 'id'));

        $parent = $this->processReport($parent);
        $this->makeDue($parent);
        $this->processReport($parent);
        $this->assertContains($child->id, array_column($this->dueRows(), 'id'));

        $child = $this->processReport($child);

        $this->assertSame(TaxReportingState::AwaitingResult, $child->status);
        $this->assertCount(2, $reporter->submitted);
    }

    public function test_a_rejected_original_keeps_the_dependent_report_waiting(): void
    {
        [$tenantId, $reporter] = $this->reportingTenant();
        $reporter->willReturn(TaxReportOutcomeKind::Rejected, 'INVALID_REQUEST');
        $original = $this->issueInvoice($tenantId, 'sm-dep-rejected');
        $this->issueStorno($tenantId, $original, 'sm-dep-rejected-storno');
        $parent = $this->processReport($this->taxReport(0));
        $this->makeDue($parent);
        $this->processReport($parent);

        $child = $this->processReport($this->taxReport(1));

        $this->assertSame(TaxReportingState::Pending, $child->status);
        $this->assertCount(1, $reporter->submitted);
        $this->assertNotContains($child->id, array_column($this->dueRows(), 'id'));
    }

    public function test_after_a_halt_the_other_reports_of_the_tenant_do_not_try_and_go_out_on_release(): void
    {
        [$tenantId, $reporter] = $this->reportingTenant();
        $reporter->willReturn(TaxReportOutcomeKind::Halted, 'INVALID_SECURITY_USER');
        $this->issueInvoice($tenantId, 'sm-halt-a');
        $this->issueInvoice($tenantId, 'sm-halt-b');
        $first = $this->processReport($this->taxReport(0));
        $this->makeDue($first);
        $first = $this->processReport($first);
        $second = $this->taxReport(1);
        $this->assertSame(TaxReportingState::Halted, $first->status);

        $second = $this->processReport($second);

        $this->assertSame(TaxReportingState::Pending, $second->status);
        $this->assertCount(1, $reporter->submitted);
        $this->assertSame([], $this->dueRows());

        event(new NavTechnicalUserCredentialsChanged($tenantId, null, ['login'], [], [], CarbonImmutable::now(), 'test'));

        $first->refresh();
        $this->assertSame(TaxReportingState::AwaitingResult, $first->status);
        $this->assertNull($first->resume_status);
        $this->assertEqualsCanonicalizing([$first->id, $second->id], array_column($this->dueRows(), 'id'));
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'invoicing-own.tax_report.released')->where('tenant_id', $tenantId)->count());

        $first = $this->processReport($first);
        $second = $this->processReport($second);

        $this->assertSame(TaxReportingState::Accepted, $first->status);
        $this->assertSame(TaxReportingState::AwaitingResult, $second->status);
        $this->assertCount(2, $reporter->submitted);
    }

    public function test_removing_the_credentials_does_not_release_a_halted_report(): void
    {
        [$tenantId, $reporter] = $this->reportingTenant();
        $reporter->willReturn(TaxReportOutcomeKind::Halted, 'INVALID_SECURITY_USER');
        $this->issueInvoice($tenantId, 'sm-halt-removed');
        $report = $this->processReport($this->taxReport());
        $this->makeDue($report);
        $report = $this->processReport($report);

        event(new NavTechnicalUserCredentialsChanged($tenantId, null, [], [], ['login'], CarbonImmutable::now(), 'test'));

        $this->assertSame(TaxReportingState::Halted, $report->refresh()->status);
    }

    public function test_a_halt_of_one_tenant_does_not_stop_another_tenant_and_a_release_does_not_touch_it(): void
    {
        [$tenantA, $reporter] = $this->reportingTenant();
        $reporter->willReturn(TaxReportOutcomeKind::Halted, 'INVALID_SECURITY_USER');
        $this->issueInvoice($tenantA, 'sm-iso-a');
        $reportA = $this->processReport($this->taxReport());
        $this->makeDue($reportA);
        $this->processReport($reportA);

        [$tenantB] = $this->readyTenant('FT', [new StubCountryProfile('HU', $reporter)]);
        $this->issueInvoice($tenantB, 'sm-iso-b');
        $reportB = $this->taxReport();
        $this->assertSame($tenantB, $reportB->tenant_id);

        $reportB = $this->processReport($reportB);

        $this->assertSame(TaxReportingState::AwaitingResult, $reportB->status);
        $this->assertCount(2, $reporter->submitted);
    }

    public function test_a_job_running_for_another_tenant_context_changes_nothing(): void
    {
        [$tenantA, $reporter] = $this->reportingTenant();
        $this->issueInvoice($tenantA, 'sm-ctx-a');
        $reportId = $this->taxReport()->id;
        [$tenantB] = $this->readyTenant('FT', [new StubCountryProfile('HU', $reporter)]);
        $this->actAsTenant($tenantB);

        $this->app->make(TaxReportProcessor::class)->process($reportId);

        $this->assertSame([], $reporter->submitted);
        $this->assertSame(TaxReportingState::Pending, OwnTaxReport::query()->withoutGlobalScopes()->whereKey($reportId)->sole()->status);
    }

    public function test_a_report_that_the_authority_never_has_stops_after_the_submission_cap_with_growing_waits(): void
    {
        [$tenantId, $reporter] = $this->reportingTenant();
        $reporter->failSubmit();
        $this->issueInvoice($tenantId, 'sm-cap');
        $report = $this->taxReport();
        $unknownWaits = [];
        $resubmitWaits = [];

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->makeDue($report);
            $before = now();
            $report = $this->processReport($report);
            $this->assertSame(TaxReportingState::Unknown, $report->status);
            $this->assertSame($attempt, $report->attempts);
            $unknownWaits[] = (int) round($before->diffInSeconds($report->next_attempt_at, false));

            $this->makeDue($report);
            $before = now();
            $report = $this->processReport($report);

            if ($attempt < 5) {
                $this->assertSame(TaxReportingState::Pending, $report->status);
                $resubmitWaits[] = (int) round($before->diffInSeconds($report->next_attempt_at, false));
            }
        }

        $this->assertEqualsWithDelta([300, 600, 900, 1800, 3600], $unknownWaits, 3);
        $this->assertEqualsWithDelta([60, 300, 900, 3600], $resubmitWaits, 3);
        $this->assertSame(TaxReportingState::Halted, $report->status);
        $this->assertSame(TaxReportingState::Pending, $report->resume_status);
        $this->assertSame('submission_attempts_exhausted', $report->last_outcome_code);
        $this->assertSame(5, $report->attempts);
        $this->assertCount(5, $reporter->submitted);
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'invoicing-own.tax_report.halted')->count());

        $this->makeDue($report);
        $this->processReport($report);
        $this->assertCount(5, $reporter->submitted);
        $this->assertSame(5, $reporter->recoveries);
    }

    public function test_the_release_after_an_exhausted_report_gives_it_a_fresh_set_of_attempts(): void
    {
        [$tenantId, $reporter] = $this->reportingTenant();
        $reporter->failSubmit();
        $this->issueInvoice($tenantId, 'sm-cap-release');
        $report = $this->taxReport();

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->makeDue($report);
            $this->processReport($report);
            $this->makeDue($report);
            $report = $this->processReport($report);
        }

        $this->assertSame(TaxReportingState::Halted, $report->status);
        $reporter->submitFailure = null;

        event(new NavTechnicalUserCredentialsChanged($tenantId, null, ['login'], [], [], CarbonImmutable::now(), 'test'));
        $report = $report->refresh();

        $this->assertSame(TaxReportingState::Pending, $report->status);
        $this->assertSame(0, $report->attempts);

        $report = $this->processReport($report);

        $this->assertSame(TaxReportingState::AwaitingResult, $report->status);
        $this->assertSame(1, $report->attempts);
    }

    public function test_a_recovery_lookup_that_keeps_failing_stops_after_the_lookup_cap(): void
    {
        [$tenantId, $reporter] = $this->reportingTenant();
        $reporter->failSubmit();
        $reporter->recoverFailure = new RuntimeException('lookup failed');
        $this->issueInvoice($tenantId, 'sm-lookup-cap');
        $report = $this->processReport($this->taxReport());

        for ($lookup = 1; $lookup <= 6; $lookup++) {
            $this->makeDue($report);
            $report = $this->processReport($report);
        }

        $this->assertSame(TaxReportingState::Halted, $report->status);
        $this->assertSame('recovery_attempts_exhausted', $report->last_outcome_code);
        $this->assertSame(TaxReportingState::Unknown, $report->resume_status);
        $this->assertCount(1, $reporter->submitted);
        $this->assertSame(6, $reporter->recoveries);
    }

    /**
     * @return list<array{id: int, tenant_id: int}>
     */
    private function dueRows(): array
    {
        return $this->app->make(DueTaxReports::class)->find(100);
    }
}
