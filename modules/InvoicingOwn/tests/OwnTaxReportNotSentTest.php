<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Tests;

use FountainTrade\Invoicing\Contracts\Country\TaxReportingState;
use FountainTrade\Invoicing\Contracts\Country\TaxReportNotSent;
use FountainTrade\InvoicingOwn\Tests\Concerns\ReportsToTaxAuthority;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class OwnTaxReportNotSentTest extends TestCase
{
    use RefreshDatabase;
    use ReportsToTaxAuthority;

    public function test_a_report_that_was_certainly_not_sent_is_retried_without_the_unknown_state_and_without_using_an_attempt(): void
    {
        [$tenantId, $reporter] = $this->reportingTenant();
        $reporter->submitFailure = TaxReportNotSent::retryLater('MAINTENANCE_MODE');
        $this->issueInvoice($tenantId, 'ns-retry');

        $report = $this->processReport($this->taxReport());

        $this->assertSame(TaxReportingState::RetryLater, $report->status);
        $this->assertSame(0, $report->attempts);
        $this->assertSame('MAINTENANCE_MODE', $report->last_outcome_code);
        $this->assertNull($report->external_reference);
        $this->assertTrue($report->next_attempt_at?->between(now()->addSeconds(50), now()->addSeconds(70)) ?? false);
        $this->assertCount(1, $reporter->submitted);
        $this->assertSame(0, $reporter->recoveries);
    }

    public function test_the_waits_between_not_sent_retries_grow_and_the_report_is_never_stopped_by_them(): void
    {
        [$tenantId, $reporter] = $this->reportingTenant();
        $reporter->submitFailure = TaxReportNotSent::retryLater('nav_outage');
        $this->issueInvoice($tenantId, 'ns-waits');
        $report = $this->taxReport();
        $waits = [];

        for ($retry = 1; $retry <= 7; $retry++) {
            $this->makeDue($report);
            $before = now();
            $report = $this->processReport($report);
            $waits[] = (int) round($before->diffInSeconds($report->next_attempt_at, false));
        }

        $this->assertEqualsWithDelta([60, 300, 900, 3600, 3600, 3600, 3600], $waits, 3);
        $this->assertSame(TaxReportingState::RetryLater, $report->status);
        $this->assertSame(0, $report->attempts);
        $this->assertCount(7, $reporter->submitted);
    }

    public function test_a_not_sent_report_goes_out_when_the_authority_becomes_reachable(): void
    {
        [$tenantId, $reporter] = $this->reportingTenant();
        $reporter->submitFailure = TaxReportNotSent::retryLater('nav_outage');
        $this->issueInvoice($tenantId, 'ns-recover');
        $report = $this->processReport($this->taxReport());

        $reporter->submitFailure = null;
        $this->makeDue($report);
        $report = $this->processReport($report);

        $this->assertSame(TaxReportingState::AwaitingResult, $report->status);
        $this->assertSame(1, $report->attempts);
        $this->assertStringStartsWith('ref-FT-', (string) $report->external_reference);
    }

    public function test_a_not_sent_halt_stops_the_report_without_using_an_attempt_and_resumes_as_pending(): void
    {
        [$tenantId, $reporter] = $this->reportingTenant();
        $reporter->submitFailure = TaxReportNotSent::halted('CREDENTIALS_MISSING');
        $this->issueInvoice($tenantId, 'ns-halted');

        $report = $this->processReport($this->taxReport());

        $this->assertSame(TaxReportingState::Halted, $report->status);
        $this->assertSame(TaxReportingState::Pending, $report->resume_status);
        $this->assertSame('CREDENTIALS_MISSING', $report->last_outcome_code);
        $this->assertSame(0, $report->attempts);
        $this->assertNull($report->next_attempt_at);
    }

    public function test_a_report_the_profile_cannot_express_is_rejected_without_a_retry_loop(): void
    {
        [$tenantId, $reporter] = $this->reportingTenant();
        $reporter->submitFailure = TaxReportNotSent::rejected('xml_unbuildable');
        $this->issueInvoice($tenantId, 'ns-rejected');

        $report = $this->processReport($this->taxReport());

        $this->assertSame(TaxReportingState::Rejected, $report->status);
        $this->assertSame('xml_unbuildable', $report->last_outcome_code);
        $this->assertNull($report->next_attempt_at);
        $this->assertCount(1, $reporter->submitted);

        $this->makeDue($report);
        $this->processReport($report);
        $this->assertCount(1, $reporter->submitted);
    }

    public function test_a_lookup_that_certainly_did_not_reach_the_authority_keeps_the_report_unknown_and_counts_no_failure(): void
    {
        [$tenantId, $reporter] = $this->reportingTenant();
        $reporter->failSubmit();
        $reporter->recoverFailure = TaxReportNotSent::retryLater('nav_outage');
        $this->issueInvoice($tenantId, 'ns-lookup');
        $report = $this->processReport($this->taxReport());

        for ($lookup = 1; $lookup <= 8; $lookup++) {
            $this->makeDue($report);
            $report = $this->processReport($report);
        }

        $this->assertSame(TaxReportingState::Unknown, $report->status);
        $this->assertSame('nav_outage', $report->last_outcome_code);
        $this->assertSame(0, $report->checks);
        $this->assertSame(8, $reporter->recoveries);
        $this->assertCount(1, $reporter->submitted);
    }

    public function test_a_lookup_halt_stops_the_report_and_resumes_it_as_unknown(): void
    {
        [$tenantId, $reporter] = $this->reportingTenant();
        $reporter->failSubmit();
        $reporter->recoverFailure = TaxReportNotSent::halted('INVALID_SECURITY_USER');
        $this->issueInvoice($tenantId, 'ns-lookup-halt');
        $report = $this->processReport($this->taxReport());
        $this->makeDue($report);

        $report = $this->processReport($report);

        $this->assertSame(TaxReportingState::Halted, $report->status);
        $this->assertSame(TaxReportingState::Unknown, $report->resume_status);
        $this->assertSame('INVALID_SECURITY_USER', $report->last_outcome_code);
    }

    public function test_a_not_sent_reason_code_is_sanitised_before_it_is_stored(): void
    {
        [$tenantId, $reporter] = $this->reportingTenant();
        $reporter->submitFailure = TaxReportNotSent::retryLater('Kiss Anna <b>secret</b>');
        $this->issueInvoice($tenantId, 'ns-sanitised');

        $report = $this->processReport($this->taxReport());

        $this->assertSame('unrecognised_code', $report->last_outcome_code);
    }
}
