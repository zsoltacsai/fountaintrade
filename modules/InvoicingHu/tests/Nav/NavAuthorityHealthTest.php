<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Tests\Nav;

use Carbon\CarbonImmutable;
use FountainTrade\Invoicing\Contracts\Country\AuthorityHealth;
use FountainTrade\Invoicing\Contracts\NavEnvironment;
use FountainTrade\Invoicing\Contracts\NavTechnicalUserCredentials;
use FountainTrade\InvoicingHu\Nav\NavCallOutcome;
use FountainTrade\InvoicingHu\Nav\NavCallResult;
use FountainTrade\InvoicingHu\Nav\NavClient;
use FountainTrade\InvoicingHu\Nav\NavOutageBreaker;
use FountainTrade\InvoicingHu\Tests\Fakes\FakeNavOnlineInvoice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

final class NavAuthorityHealthTest extends TestCase
{
    use InteractsWithTenants;
    use RefreshDatabase;

    private const array ACCOUNT = [
        'password' => 'Nav-Password-1',
        'signing_key' => 'ce-8f5e-215119fa7dd621DLMRHRLH2S',
        'exchange_key' => '0123456789abcdef',
        'tax_number' => '12345678',
    ];

    public function test_a_healthy_installation_reports_nothing(): void
    {
        $report = $this->health()->report(24);

        $this->assertFalse($report->breakerOpen());
        $this->assertSame([], $report->openOutages);
        $this->assertSame([], $report->operations);
    }

    public function test_the_calls_are_counted_per_operation_with_their_failures(): void
    {
        $fake = FakeNavOnlineInvoice::register(['techuser' => self::ACCOUNT]);
        $client = $this->app->make(NavClient::class);
        $credentials = new NavTechnicalUserCredentials([...self::ACCOUNT, 'login' => 'techuser']);

        $client->tokenExchange(NavEnvironment::Test, $credentials);
        $client->tokenExchange(NavEnvironment::Test, $credentials);
        $fake->forcedError = 'INVALID_SECURITY_USER';
        $fake->forcedStatus = 401;
        $client->tokenExchange(NavEnvironment::Test, $credentials);

        $operations = $this->health()->report(24)->operations;

        $this->assertCount(1, $operations);
        $this->assertSame('tokenExchange', $operations[0]->operation);
        $this->assertSame(3, $operations[0]->total);
        $this->assertSame(1, $operations[0]->failed);
        $this->assertSame(33.3, $operations[0]->errorRatePercent());
    }

    public function test_calls_older_than_the_window_are_not_counted(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-01-11 08:00:00'));
        FakeNavOnlineInvoice::register(['techuser' => self::ACCOUNT]);
        $this->app->make(NavClient::class)->tokenExchange(NavEnvironment::Test, new NavTechnicalUserCredentials([...self::ACCOUNT, 'login' => 'techuser']));

        $this->assertCount(1, $this->health()->report(1)->operations);

        $this->travel(2)->hours();

        $this->assertSame([], $this->health()->report(1)->operations);
        $this->assertCount(1, $this->health()->report(24)->operations);
    }

    public function test_an_open_tenant_breaker_and_a_platform_outage_are_listed_until_they_recover(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-01-11 08:00:00'));
        [$tenantId] = $this->tenantWithMember();
        $breaker = $this->app->make(NavOutageBreaker::class);

        foreach (range(1, 3) as $ignored) {
            $breaker->record(NavEnvironment::Test, $tenantId, new NavCallResult(NavCallOutcome::RetryLater, 'req', null, null, true));
        }

        $breaker->record(NavEnvironment::Production, $tenantId, new NavCallResult(NavCallOutcome::RetryLater, 'req', NavOutageBreaker::MAINTENANCE_MODE, 503));

        $report = $this->health()->report(24);

        $this->assertTrue($report->breakerOpen());
        $this->assertCount(2, $report->openOutages);

        $byEnvironment = [];

        foreach ($report->openOutages as $outage) {
            $byEnvironment[$outage->environment] = $outage;
        }

        $this->assertSame($tenantId, $byEnvironment['test']->tenantId);
        $this->assertNull($byEnvironment['production']->tenantId);
        $this->assertSame('2027-01-11 08:00:00', $byEnvironment['test']->startedAt->format('Y-m-d H:i:s'));

        $breaker->record(NavEnvironment::Test, $tenantId, new NavCallResult(NavCallOutcome::Ok, 'req', null, 200));
        $breaker->record(NavEnvironment::Production, $tenantId, new NavCallResult(NavCallOutcome::Ok, 'req', null, 200));

        $this->assertFalse($this->health()->report(24)->breakerOpen());
    }

    private function health(): AuthorityHealth
    {
        return $this->app->make(AuthorityHealth::class);
    }
}
