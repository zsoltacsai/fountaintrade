<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Tests;

use DateTimeImmutable;
use FountainTrade\Invoicing\Contracts\NavTechnicalUserCredentials;
use FountainTrade\ReceiptData\Services\NavReceiptAuthToken;
use FountainTrade\ReceiptData\Services\NavReceiptReferenceData;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class NavReceiptReferenceDataTest extends TestCase
{
    public function test_it_reads_the_vat_catalog_with_a_fresh_bearer_token(): void
    {
        Http::fakeSequence()
            ->push($this->authResponse())
            ->push('<VatCategoryResponse xmlns="http://schemas.nav.gov.hu/NTCA/1.0/receipt"><resultCode>SUCCESS</resultCode><categories><category><name>27%</name><validFrom>2026-01-01</validFrom><validTo>2026-12-31</validTo></category><category><name>AAM</name><validFrom>2026-01-01</validFrom></category></categories></VatCategoryResponse>');

        $categories = $this->referenceData()->vatCategories($this->credentials());

        $this->assertSame([
            ['name' => '27%', 'valid_from' => '2026-01-01', 'valid_to' => '2026-12-31'],
            ['name' => 'AAM', 'valid_from' => '2026-01-01', 'valid_to' => null],
        ], $categories);
        Http::assertSentCount(2);
        Http::assertSent(fn ($request): bool => str_ends_with($request->url(), '/vat-category/list')
            && $request->hasHeader('Authorization', 'Bearer sandbox-token')
            && str_contains($request->body(), '<VatCategoryRequest')
            && preg_match('/<srv:requestId>[0-9a-f-]{36}<\/srv:requestId>/', $request->body()) === 1);
    }

    public function test_a_redirect_is_never_followed_so_the_bearer_token_cannot_leave_the_nav_host(): void
    {
        Http::fakeSequence()
            ->push($this->authResponse())
            ->push('', 302, ['Location' => 'https://attacker.example/capture'])
            ->push('<VatCategoryResponse xmlns="http://schemas.nav.gov.hu/NTCA/1.0/receipt"><resultCode>SUCCESS</resultCode><categories/></VatCategoryResponse>');

        $this->assertNull($this->referenceData()->vatCategories($this->credentials()));
        Http::assertSentCount(2);
        Http::assertNotSent(fn ($request): bool => str_contains($request->url(), 'attacker.example'));
    }

    public function test_it_registers_the_software_only_when_it_is_not_already_registered(): void
    {
        Http::fakeSequence()
            ->push($this->authResponse())
            ->push('<IssuingSoftwareListResponse xmlns="http://schemas.nav.gov.hu/NTCA/1.0/receipt"><resultCode>SUCCESS</resultCode><issuingSoftwareList/></IssuingSoftwareListResponse>')
            ->push($this->authResponse())
            ->push('<CreateIssuingSoftwareResponse xmlns="http://schemas.nav.gov.hu/NTCA/1.0/receipt"><resultCode>SUCCESS</resultCode></CreateIssuingSoftwareResponse>')
            ->push($this->authResponse())
            ->push('<IssuingSoftwareListResponse xmlns="http://schemas.nav.gov.hu/NTCA/1.0/receipt"><resultCode>SUCCESS</resultCode><issuingSoftwareList><software><name>Vendolum</name></software></issuingSoftwareList></IssuingSoftwareListResponse>');

        $client = $this->referenceData();
        $credentials = $this->credentials();

        $this->assertTrue($client->registerIssuingSoftware($credentials, 'Vendolum'));
        $this->assertTrue($client->registerIssuingSoftware($credentials, 'Vendolum'));
        Http::assertSentCount(6);
        Http::assertSent(fn ($request): bool => str_ends_with($request->url(), '/issuing-software/create')
            && $request->hasHeader('Authorization', 'Bearer sandbox-token')
            && str_contains($request->body(), '<taxPayerId>12345678</taxPayerId>')
            && str_contains($request->body(), '<name>Vendolum</name>'));
    }

    public function test_it_does_not_make_a_request_for_an_invalid_software_name(): void
    {
        $client = $this->referenceData();
        $credentials = $this->credentials();

        Http::fake();
        $this->assertFalse($client->registerIssuingSoftware($credentials, '<Vendolum>'));
        Http::assertNothingSent();
    }

    public function test_it_does_not_register_when_the_software_list_is_unavailable(): void
    {
        $client = $this->referenceData();
        $credentials = $this->credentials();

        Http::fakeSequence()
            ->push($this->authResponse())
            ->push('<NavError><resultCode>ERROR</resultCode></NavError>');

        $this->assertFalse($client->registerIssuingSoftware($credentials, 'Vendolum'));
        Http::assertSentCount(2);
        Http::assertNotSent(fn ($request): bool => str_ends_with($request->url(), '/issuing-software/create'));
    }

    private function referenceData(): NavReceiptReferenceData
    {
        return new NavReceiptReferenceData($this->app->make(NavReceiptAuthToken::class));
    }

    private function credentials(): NavTechnicalUserCredentials
    {
        return new NavTechnicalUserCredentials([
            'login' => 'sandbox-user',
            'tax_number' => '12345678-1-42',
            'password' => 'sandbox-password',
            'signing_key' => 'sandbox-signing-key',
            'exchange_key' => '1234567890123456',
        ]);
    }

    private function authResponse(): string
    {
        return '<AuthTokenResponse xmlns="http://schemas.nav.gov.hu/NTCA/1.0/receipt"><token>sandbox-token</token><validTo>'.(new DateTimeImmutable('+5 minutes'))->format('Y-m-d\TH:i:s.v\Z').'</validTo></AuthTokenResponse>';
    }
}
