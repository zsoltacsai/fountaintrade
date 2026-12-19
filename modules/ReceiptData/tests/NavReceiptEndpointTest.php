<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Tests;

use Carbon\CarbonImmutable;
use FountainTrade\Invoicing\Contracts\NavTechnicalUserCredentials;
use FountainTrade\ReceiptData\Contracts\NavEnvironment;
use FountainTrade\ReceiptData\Services\NavEndpointNotAllowed;
use FountainTrade\ReceiptData\Services\NavReceiptAuthToken;
use FountainTrade\ReceiptData\Services\NavReceiptClient;
use FountainTrade\ReceiptData\Services\NavReceiptEndpoint;
use FountainTrade\ReceiptData\Services\ReceiptDataReport;
use FountainTrade\ReceiptData\Tests\Concerns\InteractsWithReceiptDataTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class NavReceiptEndpointTest extends TestCase
{
    use InteractsWithReceiptDataTenants;
    use RefreshDatabase;

    private function approveProduction(int $tenantId): void
    {
        DB::table('receipt_data_production_approvals')->insert(['tenant_id' => $tenantId, 'approved_at' => now(), 'confirmed_with' => 'tax_number', 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_the_production_endpoint_is_disabled_by_default(): void
    {
        $this->assertFalse(config('receipt-data.production_enabled'));
        $this->assertSame(NavEnvironment::Sandbox, NavReceiptEndpoint::environment());
        $this->expectException(NavEndpointNotAllowed::class);

        NavReceiptEndpoint::url('receipt/create', NavEnvironment::Production);
    }

    public function test_the_deployment_switch_alone_does_not_open_the_production_endpoint(): void
    {
        config(['receipt-data.production_enabled' => true]);

        $this->assertFalse(NavReceiptEndpoint::productionAllowed());
        $this->expectException(NavEndpointNotAllowed::class);

        NavReceiptEndpoint::url('receipt/create', NavEnvironment::Production);
    }

    public function test_the_feature_flag_alone_does_not_open_the_production_endpoint(): void
    {
        $this->enableFeature(NavReceiptEndpoint::PRODUCTION_FEATURE);

        $this->assertFalse(NavReceiptEndpoint::productionAllowed());
        $this->assertSame(NavEnvironment::Sandbox, NavReceiptEndpoint::environment());
        $this->expectException(NavEndpointNotAllowed::class);

        NavReceiptEndpoint::url('receipt/create', NavEnvironment::Production);
    }

    public function test_the_switch_and_the_flag_without_the_tenant_approval_do_not_open_the_production_endpoint(): void
    {
        [$tenantId] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);
        config(['receipt-data.production_enabled' => true]);
        $this->enableFeature(NavReceiptEndpoint::PRODUCTION_FEATURE);

        $this->assertFalse(NavReceiptEndpoint::productionAllowed());
        $this->assertFalse(NavReceiptEndpoint::verificationAllowed());
        $this->assertSame(NavEnvironment::Sandbox, NavReceiptEndpoint::environment());
        $this->expectException(NavEndpointNotAllowed::class);

        NavReceiptEndpoint::url('receipt/create', NavEnvironment::Production);
    }

    public function test_the_production_endpoint_opens_only_with_the_switch_the_flag_and_the_approval_together(): void
    {
        [$tenantId] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);
        config(['receipt-data.production_enabled' => true]);
        $this->enableFeature(NavReceiptEndpoint::PRODUCTION_FEATURE);
        $this->approveProduction($tenantId);

        $this->assertTrue(NavReceiptEndpoint::productionAllowed());
        $this->assertSame(NavEnvironment::Production, NavReceiptEndpoint::environment());
        $this->assertSame('https://receipt-if.enyugta.nav.gov.hu/v1/receipt/create', NavReceiptEndpoint::url('receipt/create', NavEnvironment::Production));
        $this->assertSame('https://bv-receipt-if.enyugta.nav.gov.hu/v1/receipt/create', NavReceiptEndpoint::url('receipt/create'));
    }

    public function test_the_verification_path_needs_the_switch_and_the_approval_but_not_the_flag_and_only_serves_the_token_endpoint(): void
    {
        [$tenantId] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);
        config(['receipt-data.production_enabled' => true]);

        $this->assertFalse(NavReceiptEndpoint::verificationAllowed());

        $this->approveProduction($tenantId);

        $this->assertTrue(NavReceiptEndpoint::verificationAllowed());
        $this->assertFalse(NavReceiptEndpoint::productionAllowed());
        $this->assertSame('https://receipt-if.enyugta.nav.gov.hu/v1/auth/token', NavReceiptEndpoint::url('auth/token', NavEnvironment::Production, verification: true));

        $this->expectException(NavEndpointNotAllowed::class);

        NavReceiptEndpoint::url('receipt/create', NavEnvironment::Production, verification: true);
    }

    public function test_an_approval_of_another_tenant_never_opens_the_production_endpoint(): void
    {
        [$tenantId] = $this->tenantWithMember();
        [$otherTenantId] = $this->tenantWithMember();
        config(['receipt-data.production_enabled' => true]);
        $this->enableFeature(NavReceiptEndpoint::PRODUCTION_FEATURE);
        $this->approveProduction($otherTenantId);
        $this->actAsTenant($tenantId);

        $this->assertFalse(NavReceiptEndpoint::verificationAllowed());
        $this->assertFalse(NavReceiptEndpoint::productionAllowed());

        $this->actAsTenant($otherTenantId);

        $this->assertTrue(NavReceiptEndpoint::productionAllowed());
    }

    public function test_the_sandbox_endpoint_stays_available_without_any_production_switch(): void
    {
        $this->assertSame('https://bv-receipt-if.enyugta.nav.gov.hu/v1/auth/token', NavReceiptEndpoint::url('auth/token'));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function refusedProductionUrls(): array
    {
        return [
            'sandbox host as production' => ['https://bv-receipt-if.enyugta.nav.gov.hu/v1'],
            'plain http' => ['http://receipt-if.enyugta.nav.gov.hu/v1'],
            'look-alike suffix' => ['https://receipt-if.enyugta.nav.gov.hu.evil.example/v1'],
            'user info' => ['https://user@receipt-if.enyugta.nav.gov.hu/v1'],
            'port' => ['https://receipt-if.enyugta.nav.gov.hu:8443/v1'],
            'query' => ['https://receipt-if.enyugta.nav.gov.hu/v1?x=1'],
            'empty' => [''],
        ];
    }

    #[DataProvider('refusedProductionUrls')]
    public function test_a_misconfigured_production_url_is_refused_even_when_production_is_enabled(string $url): void
    {
        [$tenantId] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);
        $this->approveProduction($tenantId);
        config(['receipt-data.production_enabled' => true, 'receipt-data.production_base_url' => $url]);
        $this->enableFeature(NavReceiptEndpoint::PRODUCTION_FEATURE);

        $this->expectException(NavEndpointNotAllowed::class);

        NavReceiptEndpoint::url('receipt/create', NavEnvironment::Production);
    }

    public function test_the_production_host_is_refused_as_a_sandbox_endpoint(): void
    {
        [$tenantId] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);
        $this->approveProduction($tenantId);
        config(['receipt-data.production_enabled' => true, 'receipt-data.sandbox_base_url' => 'https://receipt-if.enyugta.nav.gov.hu/v1']);
        $this->enableFeature(NavReceiptEndpoint::PRODUCTION_FEATURE);

        $this->expectException(NavEndpointNotAllowed::class);

        NavReceiptEndpoint::url('receipt/create', NavEnvironment::Sandbox);
    }

    public function test_no_request_leaves_the_application_for_a_disabled_production_endpoint(): void
    {
        Http::preventStrayRequests();
        Http::fake();
        $credentials = new NavTechnicalUserCredentials([
            'login' => 'user',
            'tax_number' => '12345678',
            'password' => 'password',
            'signing_key' => 'signing-key',
            'exchange_key' => '1234567890123456',
        ]);

        $this->assertNull($this->app->make(NavReceiptAuthToken::class)->authenticate($credentials, NavEnvironment::Production));
        Http::assertNothingSent();

        try {
            $this->app->make(NavReceiptClient::class)->create($credentials, $this->report(), 'Vendolum', 'a1b2c3d4-0000-4000-8000-000000000000', NavEnvironment::Production);
            $this->fail('The disabled production endpoint must be refused.');
        } catch (NavEndpointNotAllowed) {
            Http::assertNothingSent();
        }
    }

    private function report(): ReceiptDataReport
    {
        return new ReceiptDataReport(CarbonImmutable::parse('2026-12-01', 'Europe/Budapest'), 'HUF', 'FT-000001', [['vat' => 'A', 'sale_minor' => 1270, 'modifying_minor' => 0]], 1270, 1, 0);
    }
}
