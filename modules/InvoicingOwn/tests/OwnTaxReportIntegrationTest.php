<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Tests;

use FountainTrade\Invoicing\Contracts\Country\TaxReportingState;
use FountainTrade\Invoicing\Contracts\Country\TaxReportingStatusDirectory;
use FountainTrade\Invoicing\Contracts\InvoiceProviderCredentials;
use FountainTrade\Invoicing\Contracts\InvoiceProviderRejected;
use FountainTrade\InvoicingOwn\Console\ProcessTaxReports;
use FountainTrade\InvoicingOwn\Jobs\ProcessTaxReport;
use FountainTrade\InvoicingOwn\Lifecycle\OwnInvoicingDataPurger;
use FountainTrade\InvoicingOwn\Models\OwnDocument;
use FountainTrade\InvoicingOwn\Models\OwnTaxReport;
use FountainTrade\InvoicingOwn\Tests\Concerns\ReportsToTaxAuthority;
use FountainTrade\InvoicingOwn\Tests\Fakes\StubCountryProfile;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

final class OwnTaxReportIntegrationTest extends TestCase
{
    use RefreshDatabase;
    use ReportsToTaxAuthority;

    public function test_issuing_with_a_reporting_profile_opens_a_pending_report_and_queues_a_tenant_aware_job(): void
    {
        [$tenantId] = $this->reportingTenant();

        $this->issueInvoice($tenantId, 'int-open');

        $document = OwnDocument::query()->sole();
        $report = $this->taxReport();
        $this->assertSame(TaxReportingState::Pending, $report->status);
        $this->assertSame($document->id, $report->document_id);
        $this->assertSame($tenantId, $report->tenant_id);
        $this->assertSame('HU', $report->country_code);
        $this->assertTrue($document->issued_at->equalTo($report->due_at));
        $this->assertNull($report->depends_on_report_id);
        Queue::assertPushed(ProcessTaxReport::class, static fn (ProcessTaxReport $job): bool => $job->tenantId === $tenantId && $job->reportId === $report->id && $job->queue === 'invoicing');
    }

    public function test_a_replayed_issue_does_not_open_a_second_report_or_queue_a_second_job(): void
    {
        [$tenantId] = $this->reportingTenant();
        $invoiceId = $this->insertInvoiceRow($tenantId, 'int-replay');
        $invoice = $this->invoiceData(id: $invoiceId, tenantId: $tenantId);

        $this->ownProvider()->issue($invoice, new InvoiceProviderCredentials('own', []), 'int-replay');
        $this->ownProvider()->issue($invoice, new InvoiceProviderCredentials('own', []), 'int-replay');

        $this->assertSame(1, OwnTaxReport::query()->count());
        Queue::assertPushed(ProcessTaxReport::class, 1);
    }

    public function test_a_document_only_profile_has_no_report_job_or_status(): void
    {
        Queue::fake();
        [$tenantId] = $this->readyTenant();

        $this->issueInvoice($tenantId, 'int-document-only');

        $this->assertSame(1, OwnDocument::query()->count());
        $this->assertSame(0, OwnTaxReport::query()->count());
        Queue::assertNotPushed(ProcessTaxReport::class);
        $invoiceId = (int) OwnDocument::query()->value('invoice_id');
        $this->assertNull($this->app->make(TaxReportingStatusDirectory::class)->forInvoice($invoiceId));
    }

    public function test_a_reporting_profile_without_a_reporter_refuses_the_issue_and_leaves_no_trace(): void
    {
        Queue::fake();
        [$tenantId] = $this->readyTenant('FT', [new StubCountryProfile('HU', null, true)]);
        $invoiceId = $this->insertInvoiceRow($tenantId, 'int-no-reporter');

        try {
            $this->ownProvider()->issue($this->invoiceData(id: $invoiceId, tenantId: $tenantId), new InvoiceProviderCredentials('own', []), 'int-no-reporter');
            $this->fail('The issue must be refused.');
        } catch (InvoiceProviderRejected $rejected) {
            $this->assertSame('tax_reporter_missing', $rejected->reason);
        }

        $this->assertSame(0, OwnDocument::query()->count());
        $this->assertSame(0, OwnTaxReport::query()->count());
        $this->assertSame(1, $this->openSeriesRow()->next_sequence);
        Queue::assertNotPushed(ProcessTaxReport::class);
    }

    public function test_the_job_processes_the_report_in_its_tenant_context_and_carries_no_personal_data(): void
    {
        [$tenantId, $reporter] = $this->reportingTenant();
        $this->issueInvoice($tenantId, 'int-job');
        $report = $this->taxReport();
        $job = new ProcessTaxReport($tenantId, $report->id);

        $this->app->call($job->handle(...));

        $this->assertSame(TaxReportingState::AwaitingResult, $report->refresh()->status);
        $this->assertCount(1, $reporter->submitted);
        $this->assertSame($tenantId, $job->tenantId());
        $this->assertSame($tenantId.':'.$report->id, $job->uniqueId());
    }

    public function test_the_directory_attaches_the_status_of_many_invoices_with_one_query(): void
    {
        [$tenantId] = $this->reportingTenant();
        $ids = [];

        foreach (['a', 'b', 'c'] as $key) {
            $ids[] = $this->issueInvoice($tenantId, 'int-dir-'.$key)->id;
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        $statuses = $this->app->make(TaxReportingStatusDirectory::class)->forInvoices([...$ids, 999999]);
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertCount(1, $queries);
        $this->assertEqualsCanonicalizing($ids, array_keys($statuses));

        foreach ($statuses as $invoiceId => $status) {
            $this->assertSame($invoiceId, $status->invoiceId);
            $this->assertSame(TaxReportingState::Pending, $status->state);
            $this->assertSame('HU', $status->countryCode);
            $this->assertSame(0, $status->attempts);
            $this->assertNotNull($status->dueAt);
        }

        $this->assertSame([], $this->app->make(TaxReportingStatusDirectory::class)->forInvoices([]));
        $this->assertNull($this->app->make(TaxReportingStatusDirectory::class)->forInvoice(999999));
    }

    public function test_the_directory_never_shows_the_status_of_another_tenant(): void
    {
        [$tenantA, $reporter] = $this->reportingTenant();
        $invoice = $this->issueInvoice($tenantA, 'int-iso');
        [$tenantB] = $this->readyTenant('FT', [new StubCountryProfile('HU', $reporter)]);
        $this->actAsTenant($tenantB);

        $this->assertSame([], $this->app->make(TaxReportingStatusDirectory::class)->forInvoices([$invoice->id]));
        $this->assertNull($this->app->make(TaxReportingStatusDirectory::class)->forInvoice($invoice->id));

        $this->actAsTenant($tenantA);
        $this->assertNotNull($this->app->make(TaxReportingStatusDirectory::class)->forInvoice($invoice->id));
    }

    public function test_the_invoice_list_carries_the_reporting_state_only_for_reported_invoices(): void
    {
        [$tenantId, , $owner] = $this->reportingTenant();
        $invoice = $this->issueInvoice($tenantId, 'int-list');
        DB::table('invoicing_invoices')->where('id', $invoice->id)->update(['status' => 'issued']);

        $response = $this->actingAs($owner)->getJson(route('invoicing.index'))->assertOk();

        $response->assertJsonPath('invoices.0.id', $invoice->id)
            ->assertJsonPath('invoices.0.tax_reporting.state', 'pending')
            ->assertJsonPath('invoices.0.tax_reporting.attempts', 0)
            ->assertJsonStructure(['invoices' => [['tax_reporting' => ['state', 'label', 'attempts', 'due_at', 'first_sent_at', 'accepted_at', 'last_outcome_code']]]]);
    }

    public function test_the_invoice_list_shows_no_reporting_state_for_a_document_only_profile(): void
    {
        [$tenantId, $owner] = $this->readyTenant();
        $invoice = $this->issueInvoice($tenantId, 'int-list-plain');
        DB::table('invoicing_invoices')->where('id', $invoice->id)->update(['status' => 'issued']);

        $this->actingAs($owner)->getJson(route('invoicing.index'))
            ->assertOk()
            ->assertJsonPath('invoices.0.id', $invoice->id)
            ->assertJsonPath('invoices.0.tax_reporting', null);
    }

    public function test_the_command_queues_only_the_due_reports_and_validates_its_options(): void
    {
        [$tenantId] = $this->reportingTenant();
        $this->issueInvoice($tenantId, 'int-cmd-a');
        $this->issueInvoice($tenantId, 'int-cmd-b');
        DB::table('invoicing_own_tax_reports')->where('id', $this->taxReport(1)->id)->update(['next_attempt_at' => now()->addHour()]);
        $dueId = $this->taxReport(0)->id;
        Queue::fake();

        $this->assertSame(0, Artisan::call(ProcessTaxReports::NAME, ['--limit' => '10']));

        Queue::assertPushed(ProcessTaxReport::class, 1);
        Queue::assertPushed(ProcessTaxReport::class, static fn (ProcessTaxReport $job): bool => $job->reportId === $dueId && $job->tenantId === $tenantId);
        $this->assertSame(2, Artisan::call(ProcessTaxReports::NAME, ['--limit' => '0']));
        $this->assertSame(2, Artisan::call(ProcessTaxReports::NAME, ['--limit' => '1001']));
        $this->assertSame(2, Artisan::call(ProcessTaxReports::NAME, ['--tenant' => 'abc']));
        Queue::assertPushed(ProcessTaxReport::class, 1);
    }

    public function test_the_command_respects_the_tenant_option(): void
    {
        [$tenantA, $reporter] = $this->reportingTenant();
        $this->issueInvoice($tenantA, 'int-cmd-tenant-a');
        [$tenantB] = $this->readyTenant('FT', [new StubCountryProfile('HU', $reporter)]);
        $this->issueInvoice($tenantB, 'int-cmd-tenant-b');
        Queue::fake();

        Artisan::call(ProcessTaxReports::NAME, ['--tenant' => (string) $tenantB]);

        Queue::assertPushed(ProcessTaxReport::class, 1);
        Queue::assertPushed(ProcessTaxReport::class, static fn (ProcessTaxReport $job): bool => $job->tenantId === $tenantB);
    }

    public function test_the_command_is_scheduled_every_minute_with_a_bounded_overlap_lock(): void
    {
        $event = collect($this->app->make(Schedule::class)->events())->first(static fn ($candidate): bool => str_contains((string) $candidate->command, ProcessTaxReports::NAME));

        $this->assertNotNull($event);
        $this->assertSame('* * * * *', $event->expression);
        $this->assertTrue($event->withoutOverlapping);
        $this->assertSame(5, $event->expiresAt);
    }

    public function test_the_reports_are_retained_with_the_documents_when_the_tenant_data_is_purged(): void
    {
        [$tenantId] = $this->reportingTenant();
        $this->issueInvoice($tenantId, 'int-purge');

        $this->app->make(OwnInvoicingDataPurger::class)->purge($tenantId);

        $this->assertSame(1, DB::table('invoicing_own_tax_reports')->where('tenant_id', $tenantId)->count());
        $this->assertSame(1, DB::table('invoicing_own_documents')->where('tenant_id', $tenantId)->count());
    }

    public function test_the_migration_down_keeps_the_reports(): void
    {
        [$tenantId] = $this->reportingTenant();
        $this->issueInvoice($tenantId, 'int-down');
        $migration = require dirname(__DIR__).'/database/migrations/2026_12_31_100000_create_invoicing_own_tax_reports_table.php';

        $migration->down();

        $this->assertSame(1, DB::table('invoicing_own_tax_reports')->count());
    }

    public function test_a_corrective_document_depends_on_the_report_of_its_original(): void
    {
        [$tenantId] = $this->reportingTenant();
        $original = $this->issueInvoice($tenantId, 'int-dep-original');

        $this->issueStorno($tenantId, $original, 'int-dep-storno');

        $this->assertSame(2, OwnTaxReport::query()->count());
        $this->assertSame($this->taxReport(0)->id, $this->taxReport(1)->depends_on_report_id);
        $this->assertNull($this->taxReport(0)->depends_on_report_id);
    }
}
