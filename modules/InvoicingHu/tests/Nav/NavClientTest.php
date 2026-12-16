<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Tests\Nav;

use FountainTrade\Invoicing\Contracts\NavEnvironment;
use FountainTrade\Invoicing\Contracts\NavSoftwareIdentifier;
use FountainTrade\Invoicing\Contracts\NavTechnicalUserCredentials;
use FountainTrade\InvoicingHu\Nav\NavCallOutcome;
use FountainTrade\InvoicingHu\Nav\NavClient;
use FountainTrade\InvoicingHu\Nav\NavEndpointRefused;
use FountainTrade\InvoicingHu\Nav\NavErrorClassifier;
use FountainTrade\InvoicingHu\Nav\NavSoftwareInvalid;
use FountainTrade\InvoicingHu\Tests\Fakes\FakeNavOnlineInvoice;
use Illuminate\Support\Facades\Http;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class NavClientTest extends TestCase
{
    private const array ACCOUNT = [
        'password' => 'Nav-Password-1',
        'signing_key' => 'ce-8f5e-215119fa7dd621DLMRHRLH2S',
        'exchange_key' => '0123456789abcdef',
        'tax_number' => '12345678',
    ];

    public function test_token_exchange_succeeds_against_the_specification_based_fake_and_signs_the_request(): void
    {
        $fake = FakeNavOnlineInvoice::register(['techuser' => self::ACCOUNT]);

        $result = $this->client()->tokenExchange(NavEnvironment::Test, $this->credentials());

        $this->assertSame(NavCallOutcome::Ok, $result->call->outcome);
        $this->assertSame(FakeNavOnlineInvoice::TOKEN, $result->token?->value());
        $this->assertCount(1, $fake->requests);
        $this->assertSame(FakeNavOnlineInvoice::TEST_HOST, $fake->requests[0]['host']);
        $this->assertSame('/invoiceService/v3/tokenExchange', $fake->requests[0]['path']);
        $this->assertSame('techuser', $fake->requests[0]['login']);
        $this->assertSame('FOUNTAINTRADE-2000', $fake->requests[0]['softwareId']);
        $this->assertMatchesRegularExpression('/^[+a-zA-Z0-9_]{1,30}$/D', $fake->requests[0]['requestId']);
    }

    public function test_the_request_body_never_contains_the_secrets_in_clear_text(): void
    {
        $fake = FakeNavOnlineInvoice::register(['techuser' => self::ACCOUNT]);

        $this->client()->tokenExchange(NavEnvironment::Test, $this->credentials());

        foreach (['password', 'signing_key', 'exchange_key'] as $secret) {
            $this->assertStringNotContainsString(self::ACCOUNT[$secret], $fake->requests[0]['body']);
        }
    }

    public function test_a_wrong_signing_key_halts_with_the_authentication_code(): void
    {
        FakeNavOnlineInvoice::register(['techuser' => self::ACCOUNT]);

        $result = $this->client()->tokenExchange(NavEnvironment::Test, $this->credentials(['signing_key' => 'another-signing-key-value']));

        $this->assertSame(NavCallOutcome::Halted, $result->call->outcome);
        $this->assertSame('INVALID_REQUEST_SIGNATURE', $result->call->errorCode);
        $this->assertNull($result->token);
    }

    public function test_an_unknown_technical_user_halts(): void
    {
        FakeNavOnlineInvoice::register(['techuser' => self::ACCOUNT]);

        $result = $this->client()->tokenExchange(NavEnvironment::Test, $this->credentials(['login' => 'stranger']));

        $this->assertSame(NavCallOutcome::Halted, $result->call->outcome);
        $this->assertSame('INVALID_SECURITY_USER', $result->call->errorCode);
    }

    public function test_maintenance_and_throttling_are_retried_later(): void
    {
        $fake = FakeNavOnlineInvoice::register(['techuser' => self::ACCOUNT]);
        $fake->forcedError = 'MAINTENANCE_MODE';
        $fake->forcedStatus = 403;
        $maintenance = $this->client()->tokenExchange(NavEnvironment::Test, $this->credentials())->call->outcome;

        $fake->forcedError = 'TOO_MANY_REQUESTS';
        $fake->forcedStatus = 429;
        $throttled = $this->client()->tokenExchange(NavEnvironment::Test, $this->credentials())->call->outcome;

        $this->assertSame([NavCallOutcome::RetryLater, NavCallOutcome::RetryLater], [$maintenance, $throttled]);
    }

    public function test_any_other_error_is_rejected(): void
    {
        $fake = FakeNavOnlineInvoice::register(['techuser' => self::ACCOUNT]);
        $fake->forcedError = 'SCHEMA_VIOLATION';
        $fake->forcedStatus = 400;

        $result = $this->client()->tokenExchange(NavEnvironment::Test, $this->credentials())->call;

        $this->assertSame(NavCallOutcome::Rejected, $result->outcome);
        $this->assertSame('SCHEMA_VIOLATION', $result->errorCode);
    }

    public function test_an_unreachable_host_is_retried_later_without_leaking_the_exception(): void
    {
        $fake = FakeNavOnlineInvoice::register(['techuser' => self::ACCOUNT]);
        $fake->unreachable = true;

        $result = $this->client()->tokenExchange(NavEnvironment::Test, $this->credentials())->call;

        $this->assertSame(NavCallOutcome::RetryLater, $result->outcome);
        $this->assertSame('UNREACHABLE', $result->errorCode);
    }

    public function test_a_response_with_a_doctype_is_never_parsed(): void
    {
        $fake = FakeNavOnlineInvoice::register(['techuser' => self::ACCOUNT]);
        $fake->forcedBody = '<?xml version="1.0"?><!DOCTYPE r [<!ENTITY x SYSTEM "file:///etc/passwd">]><r><funcCode>OK</funcCode><encodedExchangeToken>&x;</encodedExchangeToken></r>';

        $result = $this->client()->tokenExchange(NavEnvironment::Test, $this->credentials());

        $this->assertSame(NavCallOutcome::Rejected, $result->call->outcome);
        $this->assertNull($result->token);
    }

    public function test_an_oversized_or_non_xml_response_is_rejected(): void
    {
        $fake = FakeNavOnlineInvoice::register(['techuser' => self::ACCOUNT]);
        $fake->forcedBody = str_repeat('a', 1048577);
        $oversized = $this->client()->tokenExchange(NavEnvironment::Test, $this->credentials())->call->outcome;

        $fake->forcedBody = 'not xml at all';
        $notXml = $this->client()->tokenExchange(NavEnvironment::Test, $this->credentials())->call->outcome;

        $this->assertSame([NavCallOutcome::Rejected, NavCallOutcome::Rejected], [$oversized, $notXml]);
    }

    public function test_a_redirect_is_not_followed(): void
    {
        $fake = FakeNavOnlineInvoice::register(['techuser' => self::ACCOUNT]);
        $fake->forcedBody = '';
        $fake->forcedStatus = 302;

        $result = $this->client()->tokenExchange(NavEnvironment::Test, $this->credentials())->call;

        $this->assertSame(NavCallOutcome::Rejected, $result->outcome);
        $this->assertSame('HTTP_302', $result->errorCode);
        $this->assertCount(1, $fake->requests);
    }

    public function test_a_token_that_cannot_be_decrypted_is_rejected(): void
    {
        FakeNavOnlineInvoice::register(['techuser' => self::ACCOUNT]);

        $result = $this->client()->tokenExchange(NavEnvironment::Test, $this->credentials(['exchange_key' => 'fedcba9876543210']));

        $this->assertSame(NavCallOutcome::Rejected, $result->call->outcome);
        $this->assertSame('INVALID_EXCHANGE_TOKEN', $result->call->errorCode);
    }

    public function test_production_is_refused_before_any_request_while_the_switch_is_off(): void
    {
        $fake = FakeNavOnlineInvoice::register(['techuser' => self::ACCOUNT]);

        try {
            $this->client()->tokenExchange(NavEnvironment::Production, $this->credentials());
            $this->fail('Production must be refused.');
        } catch (NavEndpointRefused) {
            $this->assertSame([], $fake->requests);
            Http::assertNothingSent();
        }
    }

    public function test_incomplete_credentials_halt_without_any_request(): void
    {
        $fake = FakeNavOnlineInvoice::register(['techuser' => self::ACCOUNT]);
        $blank = new NavTechnicalUserCredentials(array_fill_keys(NavTechnicalUserCredentials::FIELDS, ''));

        $token = $this->client()->tokenExchange(NavEnvironment::Test, $blank)->call;
        $taxpayer = $this->client()->queryTaxpayer(NavEnvironment::Test, $blank, '12345678')->call;

        $this->assertSame(['CREDENTIALS_MISSING', 'CREDENTIALS_MISSING'], [$token->errorCode, $taxpayer->errorCode]);
        $this->assertSame([NavCallOutcome::Halted, NavCallOutcome::Halted], [$token->outcome, $taxpayer->outcome]);
        $this->assertSame([], $fake->requests);
    }

    public function test_a_malformed_software_identifier_stops_the_call_before_any_request(): void
    {
        config(['invoicing.nav.software.id' => 'too-short']);
        $fake = FakeNavOnlineInvoice::register(['techuser' => self::ACCOUNT]);

        try {
            $this->client()->tokenExchange(NavEnvironment::Test, $this->credentials());
            $this->fail('A malformed software identifier must stop the call.');
        } catch (NavSoftwareInvalid $invalid) {
            $this->assertSame(NavSoftwareInvalid::MALFORMED_ID, $invalid->reason);
        }

        $this->assertSame([], $fake->requests);
    }

    public function test_the_placeholder_identifier_stops_a_production_call_before_any_request(): void
    {
        config(['invoicing-hu.nav.production_enabled' => true, 'invoicing.nav.software.id' => NavSoftwareIdentifier::PLACEHOLDER]);
        $fake = FakeNavOnlineInvoice::register(['techuser' => self::ACCOUNT]);

        try {
            $this->client()->queryTaxpayer(NavEnvironment::Production, $this->credentials(), '12345678');
            $this->fail('The placeholder identifier must stop a production call.');
        } catch (NavSoftwareInvalid $invalid) {
            $this->assertSame(NavSoftwareInvalid::PLACEHOLDER_ID, $invalid->reason);
        }

        $this->assertSame([], $fake->requests);
    }

    public function test_the_taxpayer_query_returns_the_validity_and_the_name(): void
    {
        $fake = FakeNavOnlineInvoice::register(['techuser' => self::ACCOUNT]);

        $result = $this->client()->queryTaxpayer(NavEnvironment::Test, $this->credentials(), '12345678');

        $this->assertTrue($result->call->succeeded());
        $this->assertTrue($result->valid);
        $this->assertSame('Minta Kereskedelmi Kft.', $result->name);
        $this->assertSame('/invoiceService/v3/queryTaxpayer', $fake->requests[0]['path']);
        $this->assertStringContainsString('<taxNumber>12345678</taxNumber>', $fake->requests[0]['body']);
    }

    public function test_the_results_do_not_expose_the_token_in_dumps_or_serialization(): void
    {
        FakeNavOnlineInvoice::register(['techuser' => self::ACCOUNT]);
        $result = $this->client()->tokenExchange(NavEnvironment::Test, $this->credentials());

        $this->assertStringNotContainsString(FakeNavOnlineInvoice::TOKEN, print_r($result, true));
        $this->assertStringNotContainsString(FakeNavOnlineInvoice::TOKEN, (string) json_encode($result));

        $this->expectException(LogicException::class);
        serialize($result->token);
    }

    #[DataProvider('classifications')]
    public function test_errors_are_classified_by_their_source(?int $status, ?string $code, NavCallOutcome $expected): void
    {
        $this->assertSame($expected, NavErrorClassifier::classify($status, $code));
    }

    /**
     * @return iterable<string, array{int|null, string|null, NavCallOutcome}>
     */
    public static function classifications(): iterable
    {
        yield 'invalid user' => [401, 'INVALID_SECURITY_USER', NavCallOutcome::Halted];
        yield 'forbidden' => [403, 'FORBIDDEN', NavCallOutcome::Halted];
        yield 'bad signature' => [401, 'INVALID_REQUEST_SIGNATURE', NavCallOutcome::Halted];
        yield 'maintenance' => [403, 'MAINTENANCE_MODE', NavCallOutcome::RetryLater];
        yield 'too many requests' => [429, 'TOO_MANY_REQUESTS', NavCallOutcome::RetryLater];
        yield 'operation failed' => [500, 'OPERATION_FAILED', NavCallOutcome::RetryLater];
        yield 'request id reuse' => [400, 'REQUEST_ID_NOT_UNIQUE', NavCallOutcome::RetryLater];
        yield 'bare 503' => [503, null, NavCallOutcome::RetryLater];
        yield 'bare 527' => [527, null, NavCallOutcome::RetryLater];
        yield 'schema violation' => [400, 'SCHEMA_VIOLATION', NavCallOutcome::Rejected];
        yield 'bare 400' => [400, null, NavCallOutcome::Rejected];
        yield 'redirect' => [302, null, NavCallOutcome::Rejected];
    }

    private function client(): NavClient
    {
        return $this->app->make(NavClient::class);
    }

    /**
     * @param  array<string, string>  $override
     */
    private function credentials(array $override = []): NavTechnicalUserCredentials
    {
        return new NavTechnicalUserCredentials([...self::ACCOUNT, 'login' => 'techuser', ...$override]);
    }
}
