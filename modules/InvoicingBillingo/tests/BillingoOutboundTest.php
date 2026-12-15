<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingBillingo\Tests;

use FountainTrade\InvoicingBillingo\Client\BillingoApiException;
use FountainTrade\InvoicingBillingo\Client\BillingoClient;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class BillingoOutboundTest extends TestCase
{
    public function test_the_api_key_is_never_sent_along_a_redirect(): void
    {
        $seen = [];
        Http::globalOptions(['handler' => HandlerStack::create(function ($request, array $options) use (&$seen) {
            $seen[] = $options['allow_redirects'] ?? true;

            return new Response(302, ['Location' => 'https://elsewhere.example/documents']);
        })]);

        try {
            $this->app->make(BillingoClient::class)->get('secret-key', 'documents');
            $this->fail('A redirect must not be treated as a successful answer.');
        } catch (BillingoApiException $exception) {
            $this->assertSame(302, $exception->httpStatus);
        }

        try {
            $this->app->make(BillingoClient::class)->post('secret-key', 'documents', []);
            $this->fail('A redirect must not be treated as a successful answer.');
        } catch (BillingoApiException) {
        }

        $this->assertSame([false, false], $seen);
    }
}
