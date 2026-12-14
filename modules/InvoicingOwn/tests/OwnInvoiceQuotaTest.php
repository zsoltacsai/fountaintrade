<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Tests;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Invoicing\Contracts\InvoiceOperation;
use FountainTrade\InvoicingOwn\Quota\IssuedDocumentCounter;
use FountainTrade\InvoicingOwn\Quota\OwnInvoiceQuota;
use FountainTrade\InvoicingOwn\Quota\OwnInvoiceQuotaExceeded;
use FountainTrade\InvoicingOwn\Quota\QuotaOutcome;
use FountainTrade\InvoicingOwn\Tests\Concerns\PreparesOwnInvoicer;
use FountainTrade\InvoicingOwn\Tests\Fakes\FixedDocumentCounter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class OwnInvoiceQuotaTest extends TestCase
{
    use PreparesOwnInvoicer;
    use RefreshDatabase;

    public function test_invoices_up_to_the_limit_are_within_and_the_next_ones_warn_up_to_three_times_the_limit(): void
    {
        $this->prepare(limit: 2);

        $this->assertSame(QuotaOutcome::Within, $this->admitAt(0));
        $this->assertSame(QuotaOutcome::Within, $this->admitAt(1));
        $this->assertSame(QuotaOutcome::OverLimitWarning, $this->admitAt(2));
        $this->assertSame(QuotaOutcome::OverLimitWarning, $this->admitAt(5));
    }

    public function test_issuing_is_blocked_above_three_times_the_limit_and_the_write_does_not_run(): void
    {
        $this->prepare(limit: 2);
        $written = false;

        try {
            $this->quota(6)->admit(InvoiceOperation::Issue, function () use (&$written): void {
                $written = true;
            });
            $this->fail('The hard limit must block the issue.');
        } catch (OwnInvoiceQuotaExceeded $exception) {
            $this->assertSame(6, $exception->limit);
            $this->assertSame(6, $exception->used);
        }

        $this->assertFalse($written);
    }

    public function test_storno_and_modification_are_always_allowed_and_a_missing_limit_means_unlimited(): void
    {
        $this->prepare(limit: 2);

        foreach ([InvoiceOperation::Storno, InvoiceOperation::Modification] as $operation) {
            $this->assertSame(QuotaOutcome::Within, $this->quota(500)->admit($operation, static fn (QuotaOutcome $outcome): QuotaOutcome => $outcome));
        }

        $this->prepare(limit: null);
        $this->assertSame(QuotaOutcome::Within, $this->admitAt(500));
    }

    public function test_the_count_runs_under_the_tenant_row_lock_inside_a_transaction(): void
    {
        $this->prepare(limit: 5);
        $events = [];
        DB::listen(static function ($query) use (&$events): void {
            if (str_contains(strtolower($query->sql), 'for update') && str_contains(strtolower($query->sql), 'tenants')) {
                $events[] = 'lock';
            }
        });
        $level = 0;
        $counter = new FixedDocumentCounter(0, function () use (&$events, &$level): void {
            $events[] = 'count';
            $level = DB::transactionLevel();
        });
        $this->app->instance(IssuedDocumentCounter::class, $counter);

        $this->app->make(OwnInvoiceQuota::class)->admit(InvoiceOperation::Issue, function () use (&$events): void {
            $events[] = 'write';
        });

        $this->assertSame(['lock', 'count', 'write'], $events);
        $this->assertGreaterThanOrEqual(1, $level);
    }

    public function test_the_month_starts_in_the_tenant_time_zone_not_in_utc(): void
    {
        $this->prepare(limit: 5);
        $this->travelTo(CarbonImmutable::parse('2026-12-31 23:30:00', 'UTC'));
        $counter = new FixedDocumentCounter(0);
        $this->app->instance(IssuedDocumentCounter::class, $counter);

        $this->app->make(OwnInvoiceQuota::class)->admit(InvoiceOperation::Issue, static fn (): null => null);

        $this->assertNotNull($counter->from);
        $this->assertSame('2027-01-01 00:00:00', $counter->from->setTimezone('Europe/Budapest')->format('Y-m-d H:i:s'));
    }

    private function prepare(?int $limit): void
    {
        [$tenantId] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);
        $this->mock(Entitlements::class, static function ($mock) use ($limit): void {
            $mock->shouldReceive('limit')->with('own_invoices_per_month')->andReturn($limit);
        });
    }

    private function quota(int $count): OwnInvoiceQuota
    {
        $this->app->instance(IssuedDocumentCounter::class, new FixedDocumentCounter($count));
        $this->app->forgetInstance(OwnInvoiceQuota::class);

        return $this->app->make(OwnInvoiceQuota::class);
    }

    private function admitAt(int $count): QuotaOutcome
    {
        return $this->quota($count)->admit(InvoiceOperation::Issue, static fn (QuotaOutcome $outcome): QuotaOutcome => $outcome);
    }
}
