<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Tests\Nav;

use DateTimeImmutable;
use FountainTrade\Invoicing\Contracts\NavEnvironment;
use FountainTrade\Invoicing\Contracts\NavTechnicalUserCredentials;
use FountainTrade\InvoicingHu\Nav\NavCallOutcome;
use FountainTrade\InvoicingHu\Nav\NavClient;
use FountainTrade\InvoicingHu\Tests\Concerns\ValidatesNavXml;
use FountainTrade\InvoicingHu\Tests\Fakes\FakeNavOnlineInvoice;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class NavClientIncomingTest extends TestCase
{
    use ValidatesNavXml;

    private const array ACCOUNT = [
        'password' => 'Nav-Password-1',
        'signing_key' => 'ce-8f5e-215119fa7dd621DLMRHRLH2S',
        'exchange_key' => '0123456789abcdef',
        'tax_number' => '12345678',
    ];

    public function test_the_digest_query_is_schema_valid_inbound_and_dated_by_the_issue_date(): void
    {
        $fake = FakeNavOnlineInvoice::register(['techuser' => self::ACCOUNT]);
        $fake->addInbound(['number' => 'SZ-1', 'issueDate' => '2026-12-01', 'original' => 'SZ-0', 'modificationIndex' => 1, 'category' => 'MODIFY', 'operation' => 'MODIFY']);

        $result = $this->client()->queryInvoiceDigest(NavEnvironment::Test, $this->credentials(), new DateTimeImmutable('2026-12-01'), new DateTimeImmutable('2026-12-31'), 1);

        $this->assertSame(NavCallOutcome::Ok, $result->call->outcome);
        $this->assertSame('/invoiceService/v3/queryInvoiceDigest', $fake->requests[0]['path']);
        $this->assertValidNavXml($fake->requests[0]['body']);
        $this->assertStringContainsString('<invoiceDirection>INBOUND</invoiceDirection>', $fake->requests[0]['body']);
        $this->assertStringContainsString('<dateFrom>2026-12-01</dateFrom>', $fake->requests[0]['body']);
        $this->assertCount(1, $result->digests);
        $digest = $result->digests[0];
        $this->assertSame(['SZ-1', '11111111', 'modify', 'SZ-0', 1], [$digest->invoiceNumber, $digest->supplierTaxNumber, strtolower($digest->category), $digest->originalInvoiceNumber, $digest->modificationIndex]);
        $this->assertSame('1000.00', $digest->netAmountHuf);
        $this->assertSame('2026-12-01 10:00:00', $digest->insertedAt);
    }

    public function test_the_data_query_is_schema_valid_and_returns_the_decoded_document(): void
    {
        $fake = FakeNavOnlineInvoice::register(['techuser' => self::ACCOUNT]);
        $fake->addInbound(['number' => 'SZ-1']);

        $plain = $this->client()->queryInvoiceData(NavEnvironment::Test, $this->credentials(), 'SZ-1', '11111111');
        $fake->compressInvoiceData = true;
        $compressed = $this->client()->queryInvoiceData(NavEnvironment::Test, $this->credentials(), 'SZ-1', '11111111');

        $this->assertValidNavXml($fake->requests[0]['body']);
        $this->assertStringContainsString('<supplierTaxNumber>11111111</supplierTaxNumber>', $fake->requests[0]['body']);
        $this->assertStringContainsString('<invoiceNumber>SZ-1</invoiceNumber>', (string) $plain->xml);
        $this->assertSame($plain->xml, $compressed->xml);
    }

    public function test_the_fake_responses_are_schema_valid_too(): void
    {
        $fake = FakeNavOnlineInvoice::register(['techuser' => self::ACCOUNT]);
        $fake->addInbound(['number' => 'SZ-1']);
        $responses = [];
        Http::fake(function ($request) use ($fake, &$responses) {
            $response = $fake->respond($request);
            $responses[] = (string) $response->wait()->getBody();

            return $response;
        });

        $this->client()->queryInvoiceDigest(NavEnvironment::Test, $this->credentials(), new DateTimeImmutable('2026-12-01'), new DateTimeImmutable('2026-12-31'));
        $this->client()->queryInvoiceData(NavEnvironment::Test, $this->credentials(), 'SZ-1', '11111111');

        $this->assertCount(2, $responses);

        foreach ($responses as $response) {
            $this->assertValidNavXml($response);
        }
    }

    public function test_a_digest_with_a_malformed_row_is_kept_without_that_row(): void
    {
        $fake = FakeNavOnlineInvoice::register(['techuser' => self::ACCOUNT]);
        $fake->addInbound(['number' => 'SZ-1']);
        $fake->addInbound(['number' => 'SZ-2', 'supplier' => 'not-a-tax-number']);

        $result = $this->client()->queryInvoiceDigest(NavEnvironment::Test, $this->credentials(), new DateTimeImmutable('2026-12-01'), new DateTimeImmutable('2026-12-31'));

        $this->assertSame(['SZ-1'], array_map(static fn ($digest): string => $digest->invoiceNumber, $result->digests));
    }

    public function test_an_invalid_or_oversized_invoice_data_is_rejected_not_decoded(): void
    {
        $fake = FakeNavOnlineInvoice::register(['techuser' => self::ACCOUNT]);
        $fake->addInbound(['number' => 'SZ-1']);
        $fake->forcedBody = '<?xml version="1.0"?><QueryInvoiceDataResponse xmlns="http://schemas.nav.gov.hu/OSA/3.0/api" xmlns:common="http://schemas.nav.gov.hu/NTCA/1.0/common"><common:result><common:funcCode>OK</common:funcCode></common:result><invoiceDataResult><invoiceData>***not base64***</invoiceData><compressedContentIndicator>false</compressedContentIndicator></invoiceDataResult></QueryInvoiceDataResponse>';

        $notBase64 = $this->client()->queryInvoiceData(NavEnvironment::Test, $this->credentials(), 'SZ-1');

        $this->assertSame('INVALID_INVOICE_DATA', $notBase64->call->errorCode);
        $this->assertNull($notBase64->xml);

        $fake->forcedBody = '<?xml version="1.0"?><QueryInvoiceDataResponse xmlns="http://schemas.nav.gov.hu/OSA/3.0/api" xmlns:common="http://schemas.nav.gov.hu/NTCA/1.0/common"><common:result><common:funcCode>OK</common:funcCode></common:result><invoiceDataResult><invoiceData>'.base64_encode('not gzip').'</invoiceData><compressedContentIndicator>true</compressedContentIndicator></invoiceDataResult></QueryInvoiceDataResponse>';

        $notGzip = $this->client()->queryInvoiceData(NavEnvironment::Test, $this->credentials(), 'SZ-1');

        $this->assertSame('INVALID_INVOICE_DATA', $notGzip->call->errorCode);

        $fake->forcedBody = '<?xml version="1.0"?><QueryInvoiceDataResponse xmlns="http://schemas.nav.gov.hu/OSA/3.0/api" xmlns:common="http://schemas.nav.gov.hu/NTCA/1.0/common"><common:result><common:funcCode>OK</common:funcCode></common:result><invoiceDataResult><invoiceData>'.str_repeat('A', NavClient::MAX_INVOICE_DATA_RESPONSE_BYTES).'</invoiceData></invoiceDataResult></QueryInvoiceDataResponse>';

        $oversized = $this->client()->queryInvoiceData(NavEnvironment::Test, $this->credentials(), 'SZ-1');

        $this->assertFalse($oversized->call->succeeded());
        $this->assertNull($oversized->xml);
    }

    public function test_the_digest_response_keeps_the_one_mebibyte_cap_while_the_data_response_may_be_larger(): void
    {
        $fake = FakeNavOnlineInvoice::register(['techuser' => self::ACCOUNT]);
        $fake->forcedBody = '<?xml version="1.0"?><QueryInvoiceDigestResponse xmlns="http://schemas.nav.gov.hu/OSA/3.0/api" xmlns:common="http://schemas.nav.gov.hu/NTCA/1.0/common"><common:result><common:funcCode>OK</common:funcCode></common:result><!--'.str_repeat('x', 1100000).'--></QueryInvoiceDigestResponse>';

        $digest = $this->client()->queryInvoiceDigest(NavEnvironment::Test, $this->credentials(), new DateTimeImmutable('2026-12-01'), new DateTimeImmutable('2026-12-31'));

        $this->assertFalse($digest->call->succeeded());

        $fake->forcedBody = null;
        $fake->addInbound(['number' => 'SZ-1', 'lines' => array_map(static fn (int $index): array => ['description' => str_repeat('d', 400), 'net' => '1000.00', 'rate' => '0.2700'], range(1, 3000))]);
        $data = $this->client()->queryInvoiceData(NavEnvironment::Test, $this->credentials(), 'SZ-1');

        $this->assertTrue($data->call->succeeded());
        $this->assertGreaterThan(1048576, strlen((string) $data->xml));
    }

    private function client(): NavClient
    {
        return $this->app->make(NavClient::class);
    }

    private function credentials(): NavTechnicalUserCredentials
    {
        return new NavTechnicalUserCredentials([...self::ACCOUNT, 'login' => 'techuser']);
    }
}
