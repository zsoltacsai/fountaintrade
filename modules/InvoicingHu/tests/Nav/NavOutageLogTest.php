<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Tests\Nav;

use Carbon\CarbonImmutable;
use FountainTrade\Invoicing\Contracts\NavEnvironment;
use FountainTrade\InvoicingHu\Nav\NavCallOutcome;
use FountainTrade\InvoicingHu\Nav\NavCallResult;
use FountainTrade\InvoicingHu\Nav\NavOutageBreaker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

final class NavOutageLogTest extends TestCase
{
    use InteractsWithTenants;
    use RefreshDatabase;

    public function test_an_outage_is_logged_when_the_breaker_opens_and_closed_when_it_recovers(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-01-11 08:00:00'));
        [$tenantId] = $this->tenantWithMember();
        $breaker = $this->app->make(NavOutageBreaker::class);

        foreach (range(1, 3) as $ignored) {
            $breaker->record(NavEnvironment::Test, $tenantId, $this->noResponse());
        }

        $this->assertTrue($breaker->isOpen(NavEnvironment::Test, $tenantId));
        $this->assertSame(1, DB::table('invoicinghu_nav_outages')->count());
        $this->assertNull(DB::table('invoicinghu_nav_outages')->value('ended_at'));
        $this->assertSame($tenantId, (int) DB::table('invoicinghu_nav_outages')->value('tenant_id'));

        $this->travelTo(CarbonImmutable::parse('2027-01-11 09:30:00'));
        $breaker->record(NavEnvironment::Test, $tenantId, new NavCallResult(NavCallOutcome::Ok, 'req', null, 200));

        $outages = $breaker->outagesSince(NavEnvironment::Test, $tenantId, CarbonImmutable::parse('2027-01-11 00:00:00'));
        $this->assertCount(1, $outages);
        $this->assertSame('2027-01-11 08:00:00', $outages[0]->startedAt->format('Y-m-d H:i:s'));
        $this->assertSame('2027-01-11 09:30:00', $outages[0]->endedAt?->format('Y-m-d H:i:s'));
        $this->assertSame($tenantId, $outages[0]->tenantId);
    }

    public function test_a_platform_maintenance_outage_applies_to_every_tenant(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-01-11 08:00:00'));
        [$tenantId] = $this->tenantWithMember();
        [$otherTenantId] = $this->tenantWithMember();
        $breaker = $this->app->make(NavOutageBreaker::class);

        $breaker->record(NavEnvironment::Test, $tenantId, new NavCallResult(NavCallOutcome::RetryLater, 'req', NavOutageBreaker::MAINTENANCE_MODE, 503));

        $this->assertNull(DB::table('invoicinghu_nav_outages')->value('tenant_id'));
        $this->assertCount(1, $breaker->outagesSince(NavEnvironment::Test, $otherTenantId, CarbonImmutable::parse('2027-01-11 00:00:00')));
        $this->assertTrue($breaker->outagesSince(NavEnvironment::Test, $otherTenantId, CarbonImmutable::parse('2027-01-11 00:00:00'))[0]->ongoing());
        $this->assertNull($breaker->outagesSince(NavEnvironment::Test, $otherTenantId, CarbonImmutable::parse('2027-01-11 00:00:00'))[0]->tenantId);
    }

    public function test_an_outage_of_another_tenant_or_environment_is_not_reported(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-01-11 08:00:00'));
        [$tenantId] = $this->tenantWithMember();
        [$otherTenantId] = $this->tenantWithMember();
        $breaker = $this->app->make(NavOutageBreaker::class);

        foreach (range(1, 3) as $ignored) {
            $breaker->record(NavEnvironment::Test, $tenantId, $this->noResponse());
        }

        $since = CarbonImmutable::parse('2027-01-11 00:00:00');
        $this->assertSame([], $breaker->outagesSince(NavEnvironment::Test, $otherTenantId, $since));
        $this->assertSame([], $breaker->outagesSince(NavEnvironment::Production, $tenantId, $since));
    }

    public function test_an_outage_whose_breaker_expired_is_closed_when_it_is_read(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-01-11 08:00:00'));
        [$tenantId] = $this->tenantWithMember();
        $breaker = $this->app->make(NavOutageBreaker::class);

        foreach (range(1, 3) as $ignored) {
            $breaker->record(NavEnvironment::Test, $tenantId, $this->noResponse());
        }

        Cache::flush();
        $this->travelTo(CarbonImmutable::parse('2027-01-12 09:00:00'));

        $outages = $breaker->outagesSince(NavEnvironment::Test, $tenantId, CarbonImmutable::parse('2027-01-11 00:00:00'));

        $this->assertFalse($outages[0]->ongoing());
        $this->assertSame('2027-01-12 09:00:00', $outages[0]->endedAt?->format('Y-m-d H:i:s'));
        $this->assertNotNull(DB::table('invoicinghu_nav_outages')->value('ended_at'));
    }

    public function test_a_long_finished_outage_is_not_returned(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-01-01 08:00:00'));
        [$tenantId] = $this->tenantWithMember();
        $breaker = $this->app->make(NavOutageBreaker::class);

        foreach (range(1, 3) as $ignored) {
            $breaker->record(NavEnvironment::Test, $tenantId, $this->noResponse());
        }

        $this->travelTo(CarbonImmutable::parse('2027-01-01 09:00:00'));
        $breaker->record(NavEnvironment::Test, $tenantId, new NavCallResult(NavCallOutcome::Ok, 'req', null, 200));

        $this->assertSame([], $breaker->outagesSince(NavEnvironment::Test, $tenantId, CarbonImmutable::parse('2027-01-05 00:00:00')));
    }

    private function noResponse(): NavCallResult
    {
        return new NavCallResult(NavCallOutcome::RetryLater, 'req', null, null, true);
    }
}
