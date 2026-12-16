<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Tests;

use FountainTrade\Invoicing\Contracts\NavEnvironment;
use FountainTrade\InvoicingHu\Console\ProbeNavCommand;
use FountainTrade\InvoicingHu\Nav\NavClient;
use FountainTrade\InvoicingHu\Tests\Concerns\PreparesNavKeys;
use FountainTrade\InvoicingHu\Tests\Fakes\FakeNavOnlineInvoice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class ProbeNavCommandTest extends TestCase
{
    use PreparesNavKeys;
    use RefreshDatabase;

    public function test_the_probe_calls_only_the_test_host_with_the_stored_test_credentials_and_prints_no_secret(): void
    {
        [$tenantId, $owner] = $this->navTenant();
        $fake = $this->fakeNav();
        $this->manager()->submit($owner, NavEnvironment::Test, $this->navValues(), 'password', null, null);

        $exit = Artisan::call(ProbeNavCommand::NAME, ['operation' => 'token', '--tenant' => (string) $tenantId]);
        $output = Artisan::output();

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('outcome: ok', $output);
        $this->assertStringContainsString('host: '.FakeNavOnlineInvoice::TEST_HOST, $output);
        $this->assertStringNotContainsString($this->navAccount['signing_key'], $output);
        $this->assertStringNotContainsString($this->navAccount['password'], $output);
        $this->assertStringNotContainsString(FakeNavOnlineInvoice::TOKEN, $output);
        $this->assertCount(2, $fake->requests);
        $this->assertSame(FakeNavOnlineInvoice::TEST_HOST, $fake->requests[1]['host']);
        $this->assertSame('/invoiceService/v3/tokenExchange', $fake->requests[1]['path']);
    }

    public function test_the_probe_stops_on_unusable_software_data_without_a_request(): void
    {
        [$tenantId, $owner] = $this->navTenant();
        $fake = $this->fakeNav();
        $this->app->forgetInstance(NavClient::class);
        config(['invoicing.nav.software.id' => 'VENDOLUM-INV-00001']);
        $this->manager()->submit($owner, NavEnvironment::Test, $this->navValues(), 'password', null, null);
        $requests = count($fake->requests);
        config(['invoicing.nav.software.id' => 'not-valid']);
        $this->app->forgetInstance(NavClient::class);

        $this->assertSame(1, Artisan::call(ProbeNavCommand::NAME, ['operation' => 'token', '--tenant' => (string) $tenantId]));
        $this->assertCount($requests, $fake->requests);
    }

    public function test_the_taxpayer_probe_needs_a_valid_tax_number(): void
    {
        [$tenantId] = $this->navTenant();
        $this->fakeNav();

        $this->assertSame(2, Artisan::call(ProbeNavCommand::NAME, ['operation' => 'taxpayer', '--tenant' => (string) $tenantId, '--taxpayer' => '12']));
        Http::assertNothingSent();
    }

    public function test_the_probe_refuses_unknown_operations_missing_tenants_and_missing_credentials(): void
    {
        [$tenantId] = $this->navTenant();
        $this->fakeNav();

        $this->assertSame(2, Artisan::call(ProbeNavCommand::NAME, ['operation' => 'invoice', '--tenant' => (string) $tenantId]));
        $this->assertSame(2, Artisan::call(ProbeNavCommand::NAME, ['operation' => 'token']));
        $this->assertSame(1, Artisan::call(ProbeNavCommand::NAME, ['operation' => 'token', '--tenant' => '999999']));
        $this->assertSame(1, Artisan::call(ProbeNavCommand::NAME, ['operation' => 'token', '--tenant' => (string) $tenantId]));
        Http::assertNothingSent();
    }
}
