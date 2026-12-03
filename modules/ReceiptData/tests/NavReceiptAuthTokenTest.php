<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Tests;

use FountainTrade\Invoicing\Contracts\NavTechnicalUserCredentials;
use FountainTrade\ReceiptData\Services\NavReceiptAuthToken;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class NavReceiptAuthTokenTest extends TestCase
{
    public function test_receipt_auth_uses_the_v12_signature_and_does_not_expose_or_store_the_token(): void
    {
        $credentials = new NavTechnicalUserCredentials([
            'login' => 'sandbox-user',
            'tax_number' => '12345678',
            'password' => 'sandbox-password',
            'signing_key' => 'sandbox-signing-key',
            'exchange_key' => '1234567890123456',
        ]);
        $token = 'opaque-sandbox-jwt-token';
        $validTo = now()->addHour()->toIso8601String();

        Http::fake(['*' => Http::response('<ns3:AuthTokenResponse xmlns:ns3="http://schemas.nav.gov.hu/NTCA/1.0/receipt"><ns3:token>'.$token.'</ns3:token><ns3:validTo>'.$validTo.'</ns3:validTo></ns3:AuthTokenResponse>')]);

        $result = $this->app->make(NavReceiptAuthToken::class)->verify($credentials);
        $requestDetails = [];
        Http::assertSent(function ($request) use (&$requestDetails): bool {
            $requestDetails = ['url' => $request->url(), 'body' => $request->body()];

            return true;
        });

        $this->assertTrue($result);
        $this->assertSame('https://bv-receipt-if.enyugta.nav.gov.hu/v1/auth/token', $requestDetails['url']);
        $this->assertStringContainsString('xmlns="http://schemas.nav.gov.hu/NTCA/1.0/receipt"', $requestDetails['body']);
        $this->assertStringContainsString('<auth:taxNumber>12345678</auth:taxNumber>', $requestDetails['body']);
        $this->assertStringContainsString(strtoupper(hash('sha512', 'sandbox-password')), $requestDetails['body']);
        $this->assertStringNotContainsString('sandbox-password', $requestDetails['body']);
        $this->assertStringNotContainsString('sandbox-signing-key', $requestDetails['body']);
        $this->assertStringNotContainsString('1234567890123456', $requestDetails['body']);
        $this->assertStringContainsString('cryptoType="SHA3-512"', $requestDetails['body']);
        $this->assertSame(['configured' => true], $credentials->jsonSerialize());
        $this->assertStringNotContainsString($token, json_encode($credentials, JSON_THROW_ON_ERROR));
        Http::assertSentCount(1);
    }

    public function test_an_expired_authentication_token_does_not_confirm_connectivity(): void
    {
        $credentials = new NavTechnicalUserCredentials([
            'login' => 'sandbox-user',
            'tax_number' => '12345678',
            'password' => 'sandbox-password',
            'signing_key' => 'sandbox-signing-key',
            'exchange_key' => '1234567890123456',
        ]);
        $validTo = now()->subMinute()->toIso8601String();
        Http::fake(['*' => Http::response('<AuthTokenResponse><token>expired</token><validTo>'.$validTo.'</validTo></AuthTokenResponse>')]);

        $this->assertFalse($this->app->make(NavReceiptAuthToken::class)->verify($credentials));
    }
}
