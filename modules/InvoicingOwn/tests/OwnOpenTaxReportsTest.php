<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Tests;

use FountainTrade\Invoicing\Contracts\Country\OpenTaxReports;
use FountainTrade\Invoicing\Contracts\Country\TaxReportingState;
use FountainTrade\InvoicingOwn\Tests\Concerns\ReportsToTaxAuthority;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class OwnOpenTaxReportsTest extends TestCase
{
    use RefreshDatabase;
    use ReportsToTaxAuthority;

    /**
     * @return array<string, array{0: TaxReportingState, 1: int}>
     */
    public static function states(): array
    {
        return [
            'pending' => [TaxReportingState::Pending, 1],
            'submitting' => [TaxReportingState::Submitting, 1],
            'awaiting result' => [TaxReportingState::AwaitingResult, 1],
            'unknown' => [TaxReportingState::Unknown, 1],
            'retry later' => [TaxReportingState::RetryLater, 1],
            'halted' => [TaxReportingState::Halted, 1],
            'accepted' => [TaxReportingState::Accepted, 0],
            'accepted with warnings' => [TaxReportingState::AcceptedWithWarnings, 0],
            'rejected' => [TaxReportingState::Rejected, 0],
        ];
    }

    #[DataProvider('states')]
    public function test_only_the_unfinished_states_count_as_open(TaxReportingState $state, int $expected): void
    {
        [$tenantId] = $this->reportingTenant();
        $this->issueInvoice($tenantId, 'open-reports-'.$state->value);
        DB::table('invoicing_own_tax_reports')->where('tenant_id', $tenantId)->update(['status' => $state->value]);

        $this->assertSame($expected, $this->app->make(OpenTaxReports::class)->countForTenant($tenantId));
    }

    public function test_the_count_is_per_tenant(): void
    {
        [$tenantId] = $this->reportingTenant();
        $this->issueInvoice($tenantId, 'open-reports-own');
        [$other] = $this->reportingTenant();

        $this->assertSame(1, $this->app->make(OpenTaxReports::class)->countForTenant($tenantId));
        $this->assertSame(0, $this->app->make(OpenTaxReports::class)->countForTenant($other));
    }
}
