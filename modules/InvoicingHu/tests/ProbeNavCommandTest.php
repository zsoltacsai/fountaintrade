<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Tests;

use FountainTrade\Invoicing\Contracts\NavEnvironment;
use FountainTrade\InvoicingHu\Console\ProbeNavCommand;
use FountainTrade\InvoicingHu\Tests\Concerns\PreparesNavKeys;
use FountainTrade\InvoicingHu\Tests\Fakes\FakeNavOnlineInvoice;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
        $fake->requests = [];

        $this->artisan(ProbeNavCommand::NAME, ['operation' => 'token', '--tenant' => (string) $tenantId])
            ->expectsOutputToContain('outcome: ok')
            ->expectsOutputToContain('host: '.FakeNavOnlineInvoice::TEST_HOST)
            ->doesntExpectOutputToContain($this->navAccount['signing_key'])
            ->doesntExpectOutputToContain(FakeNavOnlineInvoice::TOKEN)
            ->assertSuccessful();

        $this->assertCount(1, $fake->requests);
        $this->assertSame(FakeNavOnlineInvoice::TEST_HOST, $fake->requests[0]['host']);
    }

    public function test_the_taxpayer_probe_needs_a_valid_tax_number(): void
    {
        [$tenantId] = $this->navTenant();
        $this->fakeNav();

        $this->artisan(ProbeNavCommand::NAME, ['operation' => 'taxpayer', '--tenant' => (string) $tenantId, '--taxpayer' => '12'])->assertExitCode(2);
        Http::assertNothingSent();
    }

    public function test_the_probe_refuses_unknown_operations_missing_tenants_and_missing_credentials(): void
    {
        [$tenantId] = $this->navTenant();
        $this->fakeNav();

        $this->artisan(ProbeNavCommand::NAME, ['operation' => 'invoice', '--tenant' => (string) $tenantId])->assertExitCode(2);
        $this->artisan(ProbeNavCommand::NAME, ['operation' => 'token'])->assertExitCode(2);
        $this->artisan(ProbeNavCommand::NAME, ['operation' => 'token', '--tenant' => '999999'])->assertFailed();
        $this->artisan(ProbeNavCommand::NAME, ['operation' => 'token', '--tenant' => (string) $tenantId])->assertFailed();
        Http::assertNothingSent();
    }
}
