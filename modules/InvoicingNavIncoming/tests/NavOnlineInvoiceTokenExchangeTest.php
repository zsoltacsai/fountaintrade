<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingNavIncoming\Tests;

use FountainTrade\Invoicing\Contracts\NavTechnicalUserCredentials;
use FountainTrade\InvoicingNavIncoming\Services\NavOnlineInvoiceTokenExchange;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class NavOnlineInvoiceTokenExchangeTest extends TestCase
{
    public function test_the_sandbox_token_exchange_uses_hashed_credentials_and_decrypts_the_response(): void
    {
        $exchangeKey = '1234567890123456';
        $encryptedToken = openssl_encrypt('sandbox-exchange-token', 'aes-128-ecb', $exchangeKey, OPENSSL_RAW_DATA);
        $encodedToken = base64_encode((string) $encryptedToken);
        $credentials = new NavTechnicalUserCredentials([
            'login' => 'sandbox-user',
            'tax_number' => '12345678',
            'password' => 'sandbox-password',
            'signing_key' => 'sandbox-signing-key',
            'exchange_key' => $exchangeKey,
        ]);

        Http::fake(['*' => Http::response('<TokenExchangeResponse xmlns="http://schemas.nav.gov.hu/OSA/3.0/api"><result><funcCode>OK</funcCode></result><encodedExchangeToken>'.$encodedToken.'</encodedExchangeToken></TokenExchangeResponse>')]);

        $connected = $this->app->make(NavOnlineInvoiceTokenExchange::class)->verify($credentials);
        $requestDetails = [];
        Http::assertSent(function ($request) use (&$requestDetails): bool {
            $requestDetails = ['url' => $request->url(), 'body' => $request->body()];

            return true;
        });
        $this->assertSame('https://api-test.onlineszamla.nav.gov.hu/invoiceService/v3/tokenExchange', $requestDetails['url']);
        $this->assertStringContainsString('<common:login>sandbox-user</common:login>', $requestDetails['body']);
        $this->assertStringContainsString(strtoupper(hash('sha512', 'sandbox-password')), $requestDetails['body']);
        $this->assertStringNotContainsString('sandbox-password', $requestDetails['body']);
        $this->assertStringNotContainsString('sandbox-signing-key', $requestDetails['body']);
        $this->assertStringNotContainsString('1234567890123456', $requestDetails['body']);
        $this->assertStringContainsString('cryptoType="SHA3-512"', $requestDetails['body']);
        Http::assertSentCount(1);
        $this->assertTrue($connected);
    }

    public function test_a_failed_or_incomplete_sandbox_response_does_not_confirm_connectivity(): void
    {
        Http::fake(['*' => Http::response('<TokenExchangeResponse/>', 401)]);
        $credentials = new NavTechnicalUserCredentials([
            'login' => 'sandbox-user',
            'tax_number' => '12345678',
            'password' => 'sandbox-password',
            'signing_key' => 'sandbox-signing-key',
            'exchange_key' => '1234567890123456',
        ]);

        $this->assertFalse($this->app->make(NavOnlineInvoiceTokenExchange::class)->verify($credentials));
    }
}
