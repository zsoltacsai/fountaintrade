<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Tests\Nav;

use FountainTrade\Invoicing\Contracts\NavEnvironment;
use FountainTrade\InvoicingHu\Nav\NavEndpoint;
use FountainTrade\InvoicingHu\Nav\NavEndpointRefused;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class NavEndpointTest extends TestCase
{
    public function test_the_test_environment_resolves_to_the_fixed_test_host(): void
    {
        $this->assertSame(
            'https://api-test.onlineszamla.nav.gov.hu/invoiceService/v3/tokenExchange',
            NavEndpoint::for(NavEnvironment::Test)->url('tokenExchange'),
        );
    }

    public function test_production_is_refused_before_anything_else_while_the_platform_switch_is_off(): void
    {
        Http::fake();

        try {
            NavEndpoint::for(NavEnvironment::Production);
            $this->fail('The production endpoint must be refused.');
        } catch (NavEndpointRefused $refused) {
            $this->assertSame(NavEndpointRefused::PRODUCTION_DISABLED, $refused->reason);
        }

        Http::assertNothingSent();
    }

    public function test_production_resolves_to_the_fixed_production_host_when_the_switch_is_on(): void
    {
        config(['invoicing-hu.nav.production_enabled' => true]);

        $this->assertSame(
            'https://api.onlineszamla.nav.gov.hu/invoiceService/v3/queryTaxpayer',
            NavEndpoint::for(NavEnvironment::Production)->url('queryTaxpayer'),
        );
    }

    public function test_an_unknown_operation_is_refused(): void
    {
        $this->expectException(NavEndpointRefused::class);

        NavEndpoint::for(NavEnvironment::Test)->url('../../evil');
    }

    #[DataProvider('foreignUrls')]
    public function test_any_other_location_is_refused(string $url): void
    {
        $this->expectException(NavEndpointRefused::class);

        NavEndpoint::for(NavEnvironment::Test)->assertAllowed($url);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function foreignUrls(): iterable
    {
        yield 'plain http' => ['http://api-test.onlineszamla.nav.gov.hu/invoiceService/v3/tokenExchange'];
        yield 'production host on the test environment' => ['https://api.onlineszamla.nav.gov.hu/invoiceService/v3/tokenExchange'];
        yield 'suffix lookalike' => ['https://api-test.onlineszamla.nav.gov.hu.evil.example/invoiceService/v3/tokenExchange'];
        yield 'userinfo trick' => ['https://api-test.onlineszamla.nav.gov.hu@evil.example/invoiceService/v3/tokenExchange'];
        yield 'explicit port' => ['https://api-test.onlineszamla.nav.gov.hu:8443/invoiceService/v3/tokenExchange'];
        yield 'other path' => ['https://api-test.onlineszamla.nav.gov.hu/other'];
        yield 'internal address' => ['https://127.0.0.1/invoiceService/v3/tokenExchange'];
        yield 'not a url' => ['not a url'];
    }
}
