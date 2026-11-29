<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Registration;

use FountainTrade\Core\Contracts\Tenancy\CompanyType;
use FountainTrade\Core\Contracts\Tenancy\TaxpayerLookup;
use FountainTrade\Core\Contracts\Tenancy\TaxpayerLookupStatus;
use FountainTrade\Core\Contracts\Tenancy\VatStatus;
use FountainTrade\Core\Registration\NavTaxpayerLookup;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class NavTaxpayerLookupTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    public function test_the_container_resolves_the_taxpayer_lookup_contract(): void
    {
        $this->assertInstanceOf(NavTaxpayerLookup::class, $this->app->make(TaxpayerLookup::class));
    }

    public function test_it_returns_not_configured_without_sending_a_request_when_credentials_are_missing(): void
    {
        config([
            'services.nav.login' => null,
            'services.nav.password' => null,
            'services.nav.signing_key' => null,
            'services.nav.tax_number' => null,
        ]);

        Http::fake();

        $this->postJson(route('core.registration.taxpayer-lookup'), ['tax_number' => '12345678-2-42'])
            ->assertStatus(503)
            ->assertJson([
                'status' => TaxpayerLookupStatus::NotConfigured->value,
                'message' => __('core::registration.nav_lookup.not_configured'),
                'taxpayer' => null,
            ]);

        Http::assertNothingSent();
    }

    public function test_it_prefills_company_and_headquarters_data_from_nav_response(): void
    {
        $this->configureNavCredentials();

        Http::fake([
            'https://api-test.onlineszamla.nav.gov.hu/invoiceService/v3/queryTaxpayer' => Http::response(
                $this->foundXmlResponse(),
                200,
                ['Content-Type' => 'application/xml'],
            ),
        ]);

        $this->postJson(route('core.registration.taxpayer-lookup'), ['tax_number' => '12345678-2-42'])
            ->assertOk()
            ->assertJson([
                'status' => TaxpayerLookupStatus::Found->value,
                'message' => __('core::registration.nav_lookup.found'),
                'taxpayer' => [
                    'tax_number' => '12345678-2-42',
                    'legal_name' => 'FountainTrade Teszt Kft.',
                    'short_name' => 'FountainTrade',
                    'company_type' => CompanyType::Company->value,
                    'vat_status' => VatStatus::General->value,
                    'group_tax_number' => '87654321-5-41',
                    'headquarters_country' => 'HU',
                    'headquarters_postal_code' => '1051',
                    'headquarters_city' => 'Budapest',
                    'headquarters_street_name' => 'Nador',
                    'headquarters_street_type' => 'utca',
                    'headquarters_house_number' => '12 A 2',
                ],
            ]);

        Http::assertSent(static function (ClientRequest $request): bool {
            $body = $request->body();

            return $request->url() === 'https://api-test.onlineszamla.nav.gov.hu/invoiceService/v3/queryTaxpayer'
                && str_contains($body, '<taxNumber>12345678</taxNumber>')
                && str_contains($body, 'cryptoType="SHA-512"')
                && str_contains($body, 'cryptoType="SHA3-512"')
                && ! str_contains($body, 'nav-secret-password')
                && ! str_contains($body, 'nav-signing-secret-key');
        });
    }

    public function test_it_returns_not_found_when_nav_reports_invalid_taxpayer(): void
    {
        $this->configureNavCredentials();

        Http::fake([
            'https://api-test.onlineszamla.nav.gov.hu/invoiceService/v3/queryTaxpayer' => Http::response(
                $this->notFoundXmlResponse(),
                200,
                ['Content-Type' => 'application/xml'],
            ),
        ]);

        $this->postJson(route('core.registration.taxpayer-lookup'), ['tax_number' => '99999999'])
            ->assertNotFound()
            ->assertJson([
                'status' => TaxpayerLookupStatus::NotFound->value,
                'message' => __('core::registration.nav_lookup.not_found'),
                'taxpayer' => null,
            ]);
    }

    public function test_it_returns_unavailable_on_network_failure_without_leaking_secrets(): void
    {
        $this->configureNavCredentials();

        $logFile = storage_path('logs/nav-lookup-test-'.uniqid().'.log');
        config([
            'logging.default' => 'single',
            'logging.channels.single.path' => $logFile,
        ]);

        Http::fake(static function (): never {
            throw new ConnectionException('Connection timed out with nav-secret-password');
        });

        try {
            $response = $this->postJson(route('core.registration.taxpayer-lookup'), ['tax_number' => '12345678']);

            $response->assertStatus(503)
                ->assertJson([
                    'status' => TaxpayerLookupStatus::Unavailable->value,
                    'message' => __('core::registration.nav_lookup.unavailable'),
                    'taxpayer' => null,
                ]);

            $body = (string) $response->getContent();
            $this->assertStringNotContainsString('nav-secret-password', $body);
            $this->assertStringNotContainsString('nav-signing-secret-key', $body);

            $log = File::exists($logFile) ? File::get($logFile) : '';
            $this->assertStringNotContainsString('nav-secret-password', $log);
            $this->assertStringNotContainsString('nav-signing-secret-key', $log);
        } finally {
            File::delete($logFile);
        }
    }

    public function test_it_validates_tax_number_format_and_enforces_rate_limit(): void
    {
        $this->configureNavCredentials();
        Http::fake([
            'https://api-test.onlineszamla.nav.gov.hu/invoiceService/v3/queryTaxpayer' => Http::response(
                $this->notFoundXmlResponse(),
                200,
                ['Content-Type' => 'application/xml'],
            ),
        ]);

        $this->postJson(route('core.registration.taxpayer-lookup'), ['tax_number' => 'invalid'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['tax_number']);

        for ($attempt = 1; $attempt <= 9; $attempt++) {
            $this->postJson(route('core.registration.taxpayer-lookup'), ['tax_number' => '12345678'])
                ->assertNotFound();
        }

        $this->postJson(route('core.registration.taxpayer-lookup'), ['tax_number' => '12345678'])
            ->assertTooManyRequests();
    }

    private function configureNavCredentials(): void
    {
        config([
            'services.nav.base_url' => 'https://api-test.onlineszamla.nav.gov.hu/invoiceService/v3',
            'services.nav.login' => 'tech-user-01',
            'services.nav.password' => 'nav-secret-password',
            'services.nav.signing_key' => 'nav-signing-secret-key',
            'services.nav.tax_number' => '11223344',
        ]);
    }

    private function foundXmlResponse(): string
    {
        return <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<QueryTaxpayerResponse xmlns="http://schemas.nav.gov.hu/OSA/3.0/api" xmlns:ns2="http://schemas.nav.gov.hu/NTCA/1.0/common">
    <ns2:header>
        <ns2:requestId>FT2026112912000012345</ns2:requestId>
        <ns2:timestamp>2026-11-29T12:00:00.000Z</ns2:timestamp>
        <ns2:requestVersion>3.0</ns2:requestVersion>
        <ns2:headerVersion>1.0</ns2:headerVersion>
    </ns2:header>
    <ns2:result>
        <ns2:funcCode>OK</ns2:funcCode>
    </ns2:result>
    <taxpayerValidity>true</taxpayerValidity>
    <taxpayerData>
        <taxpayerName>FountainTrade Teszt Kft.</taxpayerName>
        <taxpayerShortName>FountainTrade</taxpayerShortName>
        <taxNumberDetail>
            <ns2:taxpayerId>12345678</ns2:taxpayerId>
            <ns2:vatCode>2</ns2:vatCode>
            <ns2:countyCode>42</ns2:countyCode>
        </taxNumberDetail>
        <incorporation>ORGANIZATION</incorporation>
        <vatGroupMembership>
            <vatGroupMemberTaxNumber>87654321-5-41</vatGroupMemberTaxNumber>
        </vatGroupMembership>
        <taxpayerAddressList>
            <taxpayerAddressItem>
                <taxpayerAddressType>SITE</taxpayerAddressType>
                <taxpayerAddress>
                    <ns2:countryCode>HU</ns2:countryCode>
                    <ns2:postalCode>4024</ns2:postalCode>
                    <ns2:city>Debrecen</ns2:city>
                    <ns2:streetName>Piac</ns2:streetName>
                    <ns2:publicPlaceCategory>utca</ns2:publicPlaceCategory>
                    <ns2:number>5</ns2:number>
                </taxpayerAddress>
            </taxpayerAddressItem>
            <taxpayerAddressItem>
                <taxpayerAddressType>HQ</taxpayerAddressType>
                <taxpayerAddress>
                    <ns2:countryCode>HU</ns2:countryCode>
                    <ns2:postalCode>1051</ns2:postalCode>
                    <ns2:city>Budapest</ns2:city>
                    <ns2:streetName>Nador</ns2:streetName>
                    <ns2:publicPlaceCategory>utca</ns2:publicPlaceCategory>
                    <ns2:number>12</ns2:number>
                    <ns2:building>A</ns2:building>
                    <ns2:floor>2</ns2:floor>
                </taxpayerAddress>
            </taxpayerAddressItem>
        </taxpayerAddressList>
    </taxpayerData>
</QueryTaxpayerResponse>
XML;
    }

    private function notFoundXmlResponse(): string
    {
        return <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<QueryTaxpayerResponse xmlns="http://schemas.nav.gov.hu/OSA/3.0/api" xmlns:ns2="http://schemas.nav.gov.hu/NTCA/1.0/common">
    <ns2:result>
        <ns2:funcCode>OK</ns2:funcCode>
    </ns2:result>
    <taxpayerValidity>false</taxpayerValidity>
</QueryTaxpayerResponse>
XML;
    }
}
