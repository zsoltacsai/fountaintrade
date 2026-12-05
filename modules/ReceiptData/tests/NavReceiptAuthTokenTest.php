<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Tests;

use DOMDocument;
use DOMElement;
use FountainTrade\Invoicing\Contracts\NavTechnicalUserCredentials;
use FountainTrade\ReceiptData\Services\NavReceiptAuthToken;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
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

    public function test_the_auth_token_request_follows_the_nav_receipt_schema_structure(): void
    {
        $credentials = new NavTechnicalUserCredentials([
            'login' => 'sandbox-user',
            'tax_number' => '12345678',
            'password' => 'sandbox-password',
            'signing_key' => 'sandbox-signing-key',
            'exchange_key' => '1234567890123456',
        ]);
        Http::fake(['*' => Http::response('<AuthTokenResponse/>')]);

        $this->app->make(NavReceiptAuthToken::class)->verify($credentials);

        $body = '';
        Http::assertSent(function ($request) use (&$body): bool {
            $body = $request->body();

            return true;
        });

        $receipt = 'http://schemas.nav.gov.hu/NTCA/1.0/receipt';
        $auth = 'http://schemas.nav.gov.hu/NTCA/2.0/common/authservice';
        $service = 'http://schemas.nav.gov.hu/NTCA/2.0/common/service';

        $document = new DOMDocument;
        $this->assertTrue($document->loadXML($body));
        $root = $document->documentElement;

        $this->assertSame('AuthTokenRequest', $root->localName);
        $this->assertSame($receipt, $root->namespaceURI);
        $this->assertSame(
            [[$service, 'context'], [$auth, 'auth'], [$auth, 'requestVersion'], [$auth, 'headerVersion']],
            $this->childNames($root),
        );
        $this->assertSame([[$service, 'requestId'], [$service, 'timestamp']], $this->childNames($this->child($root, $service, 'context')));
        $this->assertSame(
            [[$auth, 'login'], [$auth, 'passwordHash'], [$auth, 'taxNumber'], [$auth, 'requestSignature']],
            $this->childNames($this->child($root, $auth, 'auth')),
        );
        $this->assertSame('1.0', $this->child($root, $auth, 'requestVersion')->textContent);
        $this->assertSame('1.0', $this->child($root, $auth, 'headerVersion')->textContent);

        $context = $this->child($root, $service, 'context');
        $requestId = $this->child($context, $service, 'requestId')->textContent;
        $timestamp = $this->child($context, $service, 'timestamp')->textContent;
        $this->assertMatchesRegularExpression('/\A[+a-zA-Z0-9_]{1,30}\z/', $requestId);
        $this->assertMatchesRegularExpression('/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d{1,3})?Z\z/', $timestamp);

        $signature = $this->child($this->child($root, $auth, 'auth'), $auth, 'requestSignature');
        $this->assertSame('SHA3-512', $signature->getAttribute('cryptoType'));
        $this->assertSame(
            strtoupper(hash('sha3-512', $requestId.gmdate('YmdHis', (int) strtotime($timestamp)).'sandbox-signing-key')),
            $signature->textContent,
        );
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

    /**
     * @return iterable<string, array{string}>
     */
    public static function taxNumbers(): iterable
    {
        yield 'plain eight digits' => ['12345678'];
        yield 'plain eleven digits' => ['12345678142'];
        yield 'formatted with dashes' => ['12345678-1-42'];
        yield 'formatted with spaces' => [' 12345678 - 1 - 42 '];
    }

    #[DataProvider('taxNumbers')]
    public function test_the_auth_token_request_sends_only_the_eight_digit_taxpayer_id(string $taxNumber): void
    {
        $credentials = new NavTechnicalUserCredentials([
            'login' => 'sandbox-user',
            'tax_number' => $taxNumber,
            'password' => 'sandbox-password',
            'signing_key' => 'sandbox-signing-key',
            'exchange_key' => '1234567890123456',
        ]);
        Http::fake(['*' => Http::response('', 400)]);

        $this->app->make(NavReceiptAuthToken::class)->verify($credentials);

        Http::assertSent(function ($request): bool {
            $document = new DOMDocument;
            $document->loadXML($request->body());
            $nodes = $document->getElementsByTagNameNS('http://schemas.nav.gov.hu/NTCA/2.0/common/authservice', 'taxNumber');

            return $nodes->length === 1 && $nodes->item(0)?->textContent === '12345678';
        });
    }

    public function test_a_tax_number_without_eight_digits_sends_no_request(): void
    {
        $credentials = new NavTechnicalUserCredentials([
            'login' => 'sandbox-user',
            'tax_number' => '1234-5',
            'password' => 'sandbox-password',
            'signing_key' => 'sandbox-signing-key',
            'exchange_key' => '1234567890123456',
        ]);
        Http::fake();

        $this->assertFalse($this->app->make(NavReceiptAuthToken::class)->verify($credentials));
        Http::assertNothingSent();
    }

    /**
     * @return list<array{0: string, 1: string}>
     */
    private function childNames(DOMElement $parent): array
    {
        $names = [];

        foreach ($parent->childNodes as $node) {
            if ($node instanceof DOMElement) {
                $names[] = [(string) $node->namespaceURI, $node->localName];
            }
        }

        return $names;
    }

    private function child(DOMElement $parent, string $namespace, string $name): DOMElement
    {
        $nodes = $parent->getElementsByTagNameNS($namespace, $name);
        $node = $nodes->item(0);
        $this->assertInstanceOf(DOMElement::class, $node);

        return $node;
    }
}
