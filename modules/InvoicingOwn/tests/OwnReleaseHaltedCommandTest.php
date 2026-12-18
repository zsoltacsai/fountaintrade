<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Tests;

use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Invoicing\Contracts\Country\TaxReportingState;
use FountainTrade\Invoicing\Contracts\Country\TaxReportOutcomeKind;
use FountainTrade\InvoicingOwn\Console\ReleaseHaltedReports;
use FountainTrade\InvoicingOwn\Models\OwnTaxReport;
use FountainTrade\InvoicingOwn\Tests\Concerns\ReportsToTaxAuthority;
use FountainTrade\InvoicingOwn\Tests\Fakes\ScriptedTaxAuthorityReporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

final class OwnReleaseHaltedCommandTest extends TestCase
{
    use RefreshDatabase;
    use ReportsToTaxAuthority;

    public function test_the_command_puts_the_halted_reports_back_and_records_who_did_it_and_why(): void
    {
        [$tenantId, $reporter] = $this->haltedTenant(2);

        $exit = Artisan::call(ReleaseHaltedReports::NAME, ['--tenant' => (string) $tenantId, '--reason' => 'The technical user was fixed at NAV', '--by' => 'operator-1']);

        $this->assertSame(0, $exit, Artisan::output());
        $this->assertSame(0, OwnTaxReport::query()->where('status', TaxReportingState::Halted)->count());

        $audit = DB::table('core_audit_logs')->where('action', 'invoicing-own.tax_report.released')->where('tenant_id', $tenantId)->sole();
        $context = json_decode((string) $audit->context, true, 8, JSON_THROW_ON_ERROR);
        $this->assertSame(2, $context['released']);
        $this->assertSame('operator', $context['source']);
        $this->assertSame('operator-1', $context['operator']);
        $this->assertSame('The technical user was fixed at NAV', $context['reason']);
        $this->assertCount(2, $context['report_ids']);

        $reporter->willReturn(TaxReportOutcomeKind::Accepted, 'OK');
        $first = $this->processReport($this->taxReport(0));
        $this->assertNotSame(TaxReportingState::Halted, $first->status);
    }

    public function test_a_single_report_can_be_released_and_the_others_stay_halted(): void
    {
        [$tenantId] = $this->haltedTenant(2);
        $target = $this->taxReport(1);

        $exit = Artisan::call(ReleaseHaltedReports::NAME, ['--tenant' => (string) $tenantId, '--report' => (string) $target->id, '--reason' => 'Only this one is safe to retry']);

        $this->assertSame(0, $exit, Artisan::output());
        $this->assertNotSame(TaxReportingState::Halted, $target->refresh()->status);
        $this->assertSame(TaxReportingState::Halted, $this->taxReport(0)->status);
    }

    public function test_it_releases_only_the_named_tenants_halted_reports_and_nothing_with_a_wrong_tenant_id(): void
    {
        [$tenantA] = $this->haltedTenant(1);
        [$tenantB] = $this->haltedTenant(1);
        $this->assertNotSame($tenantA, $tenantB);

        $wrong = Artisan::call(ReleaseHaltedReports::NAME, ['--tenant' => (string) ($tenantB + 1000), '--reason' => 'Wrong tenant id on purpose']);

        $this->assertSame(1, $wrong);
        $this->assertSame(TaxReportingState::Halted, $this->reportOf($tenantA)->status);
        $this->assertSame(TaxReportingState::Halted, $this->reportOf($tenantB)->status);

        $exit = Artisan::call(ReleaseHaltedReports::NAME, ['--tenant' => (string) $tenantA, '--reason' => 'Tenant A was fixed at NAV']);

        $this->assertSame(0, $exit, Artisan::output());
        $this->assertNotSame(TaxReportingState::Halted, $this->reportOf($tenantA)->status);
        $this->assertSame(TaxReportingState::Halted, $this->reportOf($tenantB)->status);
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'invoicing-own.tax_report.released')->where('tenant_id', $tenantA)->count());
        $this->assertSame(0, DB::table('core_audit_logs')->where('action', 'invoicing-own.tax_report.released')->where('tenant_id', $tenantB)->count());
    }

    public function test_a_failing_audit_write_rolls_the_release_back(): void
    {
        [$tenantId] = $this->haltedTenant(2);
        $this->app->instance(AuditLog::class, new class implements AuditLog
        {
            public function record(AuditEntry $entry): void
            {
                throw new RuntimeException('The audit store is unavailable.');
            }

            public function recent(?int $tenantId = null, int $limit = 50): array
            {
                return [];
            }
        });

        try {
            Artisan::call(ReleaseHaltedReports::NAME, ['--tenant' => (string) $tenantId, '--reason' => 'The audit store is down on purpose']);
            $this->fail('The command should have failed with the audit write.');
        } catch (RuntimeException $failure) {
            $this->assertSame('The audit store is unavailable.', $failure->getMessage());
        }

        $this->assertSame(2, OwnTaxReport::query()->where('status', TaxReportingState::Halted)->count());
        $this->assertSame(0, DB::table('core_audit_logs')->where('action', 'invoicing-own.tax_report.released')->count());
    }

    public function test_an_unknown_tenant_is_refused(): void
    {
        [$tenantId] = $this->haltedTenant(1);

        $exit = Artisan::call(ReleaseHaltedReports::NAME, ['--tenant' => (string) ($tenantId + 1000), '--reason' => 'This tenant does not exist']);

        $this->assertSame(1, $exit);
        $this->assertSame(TaxReportingState::Halted, $this->taxReport(0)->status);
    }

    public function test_a_tenant_without_halted_reports_is_not_an_error_and_writes_no_audit_entry(): void
    {
        [$tenantId, $reporter] = $this->reportingTenant();
        $reporter->willReturn(TaxReportOutcomeKind::Accepted, 'OK');
        $this->issueInvoice($tenantId, 'release-none');

        $exit = Artisan::call(ReleaseHaltedReports::NAME, ['--tenant' => (string) $tenantId, '--reason' => 'Nothing is halted here']);

        $this->assertSame(0, $exit, Artisan::output());
        $this->assertSame(0, DB::table('core_audit_logs')->where('action', 'invoicing-own.tax_report.released')->count());
    }

    public function test_a_report_that_is_not_halted_is_refused_when_named(): void
    {
        [$tenantId, $reporter] = $this->reportingTenant();
        $reporter->willReturn(TaxReportOutcomeKind::Accepted, 'OK');
        $this->issueInvoice($tenantId, 'release-named');
        $report = $this->taxReport();

        $exit = Artisan::call(ReleaseHaltedReports::NAME, ['--tenant' => (string) $tenantId, '--report' => (string) $report->id, '--reason' => 'This report is not halted']);

        $this->assertSame(1, $exit);
        $this->assertSame(0, DB::table('core_audit_logs')->where('action', 'invoicing-own.tax_report.released')->count());
    }

    public function test_the_options_are_validated_before_anything_changes(): void
    {
        [$tenantId] = $this->haltedTenant(1);

        $this->assertSame(2, Artisan::call(ReleaseHaltedReports::NAME, ['--reason' => 'A reason that is long enough']));
        $this->assertSame(2, Artisan::call(ReleaseHaltedReports::NAME, ['--tenant' => 'abc', '--reason' => 'A reason that is long enough']));
        $this->assertSame(2, Artisan::call(ReleaseHaltedReports::NAME, ['--tenant' => (string) $tenantId]));
        $this->assertSame(2, Artisan::call(ReleaseHaltedReports::NAME, ['--tenant' => (string) $tenantId, '--reason' => 'short']));
        $this->assertSame(2, Artisan::call(ReleaseHaltedReports::NAME, ['--tenant' => (string) $tenantId, '--report' => '0', '--reason' => 'A reason that is long enough']));
        $valid = ['--tenant' => (string) $tenantId, '--reason' => 'A reason that is long enough'];

        foreach (['--by' => ['', str_repeat('a', 65), 'two words', "trailing\n", "line\nbreak", 'név', 'a/b', '<script>']] as $option => $values) {
            foreach ($values as $value) {
                $this->assertSame(2, Artisan::call(ReleaseHaltedReports::NAME, [...$valid, $option => $value]), 'Operator '.json_encode($value).' should be refused.');
            }
        }

        $this->assertSame(2, Artisan::call(ReleaseHaltedReports::NAME, [...$valid, '--reason' => str_repeat('x', ReleaseHaltedReports::MAXIMUM_REASON_LENGTH + 1)]));
        $this->assertSame(2, Artisan::call(ReleaseHaltedReports::NAME, [...$valid, '--reason' => "First line\nsecond line"]));
        $this->assertSame(TaxReportingState::Halted, $this->taxReport(0)->status);

        $this->assertSame(0, Artisan::call(ReleaseHaltedReports::NAME, [...$valid, '--by' => 'ops.user_1:ft@host-2', '--reason' => str_repeat('x', ReleaseHaltedReports::MAXIMUM_REASON_LENGTH)]), Artisan::output());
        $this->assertNotSame(TaxReportingState::Halted, $this->taxReport(0)->status);
    }

    private function reportOf(int $tenantId): OwnTaxReport
    {
        return OwnTaxReport::withoutTenantScope()->where('tenant_id', $tenantId)->orderBy('id')->firstOrFail();
    }

    /**
     * @return array{0: int, 1: ScriptedTaxAuthorityReporter}
     */
    private function haltedTenant(int $reports): array
    {
        [$tenantId, $reporter] = $this->reportingTenant();
        $reporter->willReturn(TaxReportOutcomeKind::Halted, 'INVALID_SECURITY_USER');

        for ($index = 0; $index < $reports; $index++) {
            $this->issueInvoice($tenantId, 'release-halt-'.$tenantId.'-'.$index);
        }

        $first = $this->taxReport(0);
        $this->processReport($first);
        $this->makeDue($first);
        $first = $this->processReport($first);
        $this->assertSame(TaxReportingState::Halted, $first->status);

        for ($index = 1; $index < $reports; $index++) {
            DB::table('invoicing_own_tax_reports')->where('id', $this->taxReport($index)->id)->update(['status' => TaxReportingState::Halted->value, 'resume_status' => TaxReportingState::Pending->value, 'next_attempt_at' => null]);
        }

        return [$tenantId, $reporter];
    }
}
