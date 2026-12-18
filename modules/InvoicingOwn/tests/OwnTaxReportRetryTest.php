<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Tests;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Invoicing\Contracts\Country\TaxReportingState;
use FountainTrade\Invoicing\Contracts\Country\TaxReportOutcomeKind;
use FountainTrade\Invoicing\Contracts\InvoiceData;
use FountainTrade\InvoicingOwn\Console\CheckReportingDeadlines;
use FountainTrade\InvoicingOwn\Jobs\ProcessTaxReport;
use FountainTrade\InvoicingOwn\Models\OwnDocument;
use FountainTrade\InvoicingOwn\Models\OwnInvoicingSetting;
use FountainTrade\InvoicingOwn\Reporting\TaxReportRetries;
use FountainTrade\InvoicingOwn\Reporting\TaxReportRetryRefused;
use FountainTrade\InvoicingOwn\Tests\Concerns\ReportsToTaxAuthority;
use FountainTrade\InvoicingOwn\Tests\Fakes\ScriptedTaxAuthorityReporter;
use FountainTrade\InvoicingOwn\Tests\Fakes\StubCountryProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

final class OwnTaxReportRetryTest extends TestCase
{
    use RefreshDatabase;
    use ReportsToTaxAuthority;

    private CarbonImmutable $base;

    protected function setUp(): void
    {
        parent::setUp();
        $this->base = CarbonImmutable::parse('2027-01-11 08:00:00');
        $this->travelTo($this->base);
    }

    public function test_a_storno_waiting_for_a_rejected_original_never_blocks_issuance_and_escalates_separately(): void
    {
        [$tenantId, $reporter] = $this->reportingTenant();
        $reporter->willReturn(TaxReportOutcomeKind::Rejected, 'INVOICE_NUMBER_NOT_UNIQUE');
        $this->rejectedOriginalWithStorno($tenantId, $reporter);

        $this->travelTo($this->base->addHours(30));
        $this->assertSame(0, Artisan::call(CheckReportingDeadlines::NAME));
        $this->assertFalse($this->blocked($tenantId));
        $this->assertSame(0, DB::table('invoicing_own_deadline_alerts')->count());

        $this->travelTo($this->base->addDays(10));
        $this->assertSame(0, Artisan::call(CheckReportingDeadlines::NAME));

        $this->assertFalse($this->blocked($tenantId));
        $this->assertSame(1, DB::table('invoicing_own_deadline_alerts')->where('level', 'waiting')->where('report_id', $this->taxReport(1)->id)->count());
        $this->assertSame(1, DB::table('invoicing_own_deadline_alerts')->where('level', 'manual')->where('report_id', $this->taxReport(0)->id)->count());
        $this->assertSame(TaxReportingState::Pending, $this->taxReport(1)->status);
    }

    public function test_a_report_waiting_for_an_accepted_or_pending_parent_still_counts_towards_the_block(): void
    {
        [$tenantId] = $this->reportingTenant();
        $original = $this->issueInvoice($tenantId, 'wait-original');
        $this->issueStorno($tenantId, $original, 'wait-storno');

        $this->travelTo($this->base->addHours(25));
        $this->assertSame(0, Artisan::call(CheckReportingDeadlines::NAME));

        $this->assertTrue($this->blocked($tenantId));
    }

    public function test_an_awaiting_result_report_that_never_settles_escalates_and_blocks(): void
    {
        [$tenantId, $reporter] = $this->reportingTenant();
        $reporter->willReturn(TaxReportOutcomeKind::RetryLater, 'transaction_missing');
        $this->issueInvoice($tenantId, 'await-stuck');
        $report = $this->processReport($this->taxReport(0));
        $this->assertSame(TaxReportingState::AwaitingResult, $report->status);

        $this->travelTo($this->base->addHours(25));
        $this->assertSame(0, Artisan::call(CheckReportingDeadlines::NAME));

        $this->assertTrue($this->blocked($tenantId));
    }

    public function test_a_rejected_report_can_be_resubmitted_and_the_waiting_storno_then_goes_out(): void
    {
        [$tenantId, $reporter, $owner] = $this->reportingTenant();
        $reporter->willReturn(TaxReportOutcomeKind::Rejected, 'SCHEMA_VIOLATION');
        $this->rejectedOriginalWithStorno($tenantId, $reporter);
        $rejected = $this->taxReport(0);
        $number = OwnDocument::query()->findOrFail($rejected->document_id)->document_number;
        Queue::fake();

        $retried = $this->retries()->retry($tenantId, $rejected->id, $owner->id);

        $this->assertSame(TaxReportingState::Pending, $retried->status);
        $this->assertSame(1, $retried->resubmissions);
        $this->assertSame(0, $retried->attempts);
        $this->assertNull($retried->external_reference);
        $this->assertSame([$number], $reporter->superseded);
        Queue::assertPushed(ProcessTaxReport::class, 1);
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'invoicing-own.tax_report.retried')->where('actor_id', $owner->id)->count());

        $submittedBefore = count($reporter->submitted);
        $parent = $this->processReport($retried);
        $this->assertSame(TaxReportingState::AwaitingResult, $parent->status);
        $this->makeDue($parent);
        $parent = $this->processReport($parent);
        $this->assertSame(TaxReportingState::Accepted, $parent->status);

        $child = $this->processReport($this->taxReport(1));
        $this->assertSame(TaxReportingState::AwaitingResult, $child->status);
        $this->assertSame($submittedBefore + 2, count($reporter->submitted));
    }

    public function test_a_resubmission_needs_the_issue_permission_a_retryable_state_and_respects_the_limits(): void
    {
        [$tenantId, $reporter, $owner] = $this->reportingTenant();
        $reporter->willReturn(TaxReportOutcomeKind::Rejected, 'SCHEMA_VIOLATION');
        $this->issueInvoice($tenantId, 'retry-limits');
        $report = $this->processReport($this->taxReport(0));
        $this->makeDue($report);
        $report = $this->processReport($report);
        $this->assertSame(TaxReportingState::Rejected, $report->status);

        $this->assertRetryRefused('not_authorized', fn () => $this->retries()->retry($tenantId, $report->id, User::factory()->create()->id));
        $this->assertRetryRefused('not_found', fn () => $this->retries()->retry($tenantId, $report->id + 999, $owner->id));

        $this->retries()->retry($tenantId, $report->id, $owner->id);
        $this->assertRetryRefused('not_retryable', fn () => $this->retries()->retry($tenantId, $report->id, $owner->id));

        $limit = TaxReportRetries::limit();

        for ($round = 1; $round < $limit; $round++) {
            DB::table('invoicing_own_tax_reports')->where('id', $report->id)->update(['status' => TaxReportingState::Rejected->value]);
            $this->assertRetryRefused('retry_too_soon', fn () => $this->retries()->retry($tenantId, $report->id, $owner->id));
            $this->travelTo(now()->addSeconds(TaxReportRetries::cooldownSeconds() + 1));
            $this->retries()->retry($tenantId, $report->id, $owner->id);
        }

        DB::table('invoicing_own_tax_reports')->where('id', $report->id)->update(['status' => TaxReportingState::Rejected->value]);
        $this->travelTo(now()->addSeconds(TaxReportRetries::cooldownSeconds() + 1));
        $this->assertRetryRefused('retry_limit_reached', fn () => $this->retries()->retry($tenantId, $report->id, $owner->id));
        $this->assertSame($limit, $report->refresh()->resubmissions);
    }

    public function test_a_halted_report_can_be_released_by_the_tenant_and_other_tenants_cannot_touch_it(): void
    {
        [$tenantId, , $owner] = $this->reportingTenant();
        $this->issueInvoice($tenantId, 'retry-halted');
        $report = $this->taxReport(0);
        DB::table('invoicing_own_tax_reports')->where('id', $report->id)->update(['status' => TaxReportingState::Halted->value, 'resume_status' => TaxReportingState::Pending->value, 'next_attempt_at' => null]);

        [$otherTenantId, $otherOwner] = $this->readyTenant('OT', [new StubCountryProfile('HU', new ScriptedTaxAuthorityReporter)]);
        $this->assertRetryRefused('not_found', fn () => $this->retries()->retry($otherTenantId, $report->id, $otherOwner->id));
        $this->assertSame(TaxReportingState::Halted, $report->refresh()->status);

        $this->app->make(ManagesTenantContext::class)->runAs($tenantId, fn () => $this->retries()->retry($tenantId, $report->id, $owner->id));

        $report->refresh();
        $this->assertSame(TaxReportingState::Pending, $report->status);
        $this->assertSame(1, $report->resubmissions);
        $this->assertNotNull($report->next_attempt_at);
    }

    public function test_the_retry_endpoint_is_scoped_to_the_tenant_and_the_permission(): void
    {
        [$tenantId, $reporter, $owner] = $this->reportingTenant();
        $reporter->willReturn(TaxReportOutcomeKind::Rejected, 'SCHEMA_VIOLATION');
        $invoice = $this->issueInvoice($tenantId, 'retry-http');
        $report = $this->processReport($this->taxReport(0));
        $this->makeDue($report);
        $this->processReport($report);
        $url = '/app/invoicing/'.$invoice->id.'/tax-report/retry';

        [, $cashier] = $this->tenantWithMember(SystemRole::Cashier);
        DB::table('core_tenant_user')->where('user_id', $cashier->id)->update(['tenant_id' => $tenantId]);
        DB::table('core_model_has_roles')->where('model_id', $cashier->id)->update(['tenant_id' => $tenantId]);
        $this->actingAs($cashier)->postJson($url)->assertStatus(403);

        [, $otherOwner] = $this->readyTenant('OT', [new StubCountryProfile('HU', new ScriptedTaxAuthorityReporter)]);
        $this->actingAs($otherOwner)->postJson($url)->assertNotFound();
        $this->assertSame(TaxReportingState::Rejected, $report->refresh()->status);

        $this->actingAs($owner)->postJson($url)->assertStatus(202)->assertJson(['status' => 'pending', 'resubmissions' => 1]);
        $this->actingAs($owner)->postJson($url)->assertUnprocessable()->assertJsonValidationErrors('invoice');
    }

    private function rejectedOriginalWithStorno(int $tenantId, ScriptedTaxAuthorityReporter $reporter): InvoiceData
    {
        $original = $this->issueInvoice($tenantId, 'rej-original');
        $this->issueStorno($tenantId, $original, 'rej-storno');
        $parent = $this->processReport($this->taxReport(0));
        $this->makeDue($parent);
        $parent = $this->processReport($parent);
        $this->assertSame(TaxReportingState::Rejected, $parent->status);
        $this->assertSame(TaxReportingState::Pending, $this->processReport($this->taxReport(1))->status);

        return $original;
    }

    private function retries(): TaxReportRetries
    {
        return $this->app->make(TaxReportRetries::class);
    }

    private function blocked(int $tenantId): bool
    {
        return OwnInvoicingSetting::query()->withoutGlobalScopes()->where('tenant_id', $tenantId)->value('issuance_blocked_at') !== null;
    }

    private function assertRetryRefused(string $reason, callable $call): void
    {
        try {
            $call();
            $this->fail('The retry should have been refused with '.$reason.'.');
        } catch (TaxReportRetryRefused $refused) {
            $this->assertSame($reason, $refused->reason);
        }
    }
}
