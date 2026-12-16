<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Tests;

use Carbon\CarbonImmutable;
use DateTimeImmutable;
use FountainTrade\Invoicing\Contracts\NavTechnicalUserCredentials;
use FountainTrade\ReceiptData\Services\NavEndpointNotAllowed;
use FountainTrade\ReceiptData\Services\NavOutcomeKind;
use FountainTrade\ReceiptData\Services\NavReceiptAuthToken;
use FountainTrade\ReceiptData\Services\NavReceiptClient;
use FountainTrade\ReceiptData\Services\ReceiptDataReport;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use SimpleXMLElement;
use Tests\TestCase;

final class NavReceiptClientTest extends TestCase
{
    private const string NS = 'http://schemas.nav.gov.hu/NTCA/1.0/receipt';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    public function test_the_create_request_matches_the_nav_schema_shape_and_carries_no_credentials(): void
    {
        Http::fake([
            '*/auth/token' => Http::response($this->authResponse()),
            '*/receipt/create' => Http::response($this->createResponse('12345678_20261205_7')),
        ]);

        $outcome = $this->client()->create($this->credentials(), $this->report(), 'Vendolum', 'req-1');

        $this->assertSame(NavOutcomeKind::Accepted, $outcome->kind);
        $this->assertSame('12345678_20261205_7', $outcome->receiptId);
        Http::assertSent(function (Request $request): bool {
            if (! str_ends_with($request->url(), '/receipt/create')) {
                return false;
            }

            $xml = new SimpleXMLElement($request->body());
            $xml->registerXPathNamespace('r', self::NS);
            $xml->registerXPathNamespace('s', 'http://schemas.nav.gov.hu/NTCA/2.0/common/service');
            $categories = $this->xpathNodes($xml, '//r:vatCategoryItems/r:vatCategory');

            return $request->hasHeader('Authorization', 'Bearer sandbox-token')
                && $xml->getName() === 'CreateReceiptRequest'
                && $this->xpathValue($xml, '//s:context/s:requestId') === 'req-1'
                && $this->xpathValue($xml, '//r:taxPayerId') === '12345678'
                && $this->xpathValue($xml, '//r:issuingSoftware/r:name') === 'Vendolum'
                && $this->xpathValue($xml, '//r:applicableDate') === '2026-12-05'
                && $this->xpathValue($xml, '//r:serialNumber') === 'FT-000001'
                && $this->xpathValue($xml, '//r:currency') === 'HUF'
                && $this->xpathValue($xml, '//r:exchangeRate') === '1'
                && count($categories) === 2
                && (string) $categories[0]->children(self::NS)->vat === '27%'
                && (string) $categories[0]->children(self::NS)->saleDocument === '3810.00'
                && (string) $categories[0]->children(self::NS)->modifyingDocument === '-2540.00'
                && (string) $categories[1]->children(self::NS)->vat === 'AAM'
                && (string) $categories[1]->children(self::NS)->modifyingDocument === '0.00'
                && $this->xpathValue($xml, '//r:total') === '1270.00'
                && $this->xpathValue($xml, '//r:numberOfSaleDocument') === '2'
                && $this->xpathValue($xml, '//r:numberOfModifyingDocument') === '2'
                && ! str_contains($request->body(), 'sandbox-password')
                && ! str_contains($request->body(), 'sandbox-signing-key')
                && ! str_contains($request->body(), 'sandbox-token');
        });
    }

    /**
     * @return iterable<string, array{0: int, 1: string, 2: NavOutcomeKind, 3: ?string}>
     */
    public static function responseClassification(): iterable
    {
        yield 'unregistered software is permanent' => [200, self::error('EPGP0002'), NavOutcomeKind::Rejected, 'EPGP0002'];
        yield 'duplicate category is permanent' => [200, self::error('EPGP0020'), NavOutcomeKind::Rejected, 'EPGP0020'];
        yield 'validation failure is permanent' => [400, self::error('EPGP9001'), NavOutcomeKind::Rejected, 'EPGP9001'];
        yield 'internal error is retried as not processed' => [500, self::error('EPGP9000'), NavOutcomeKind::Transient, 'EPGP9000'];
        yield 'save error has an unknown outcome' => [200, self::error('EPGP0010'), NavOutcomeKind::Unknown, 'EPGP0010'];
        yield 'server error with an unlisted code has an unknown outcome' => [503, self::error('EPGP9999'), NavOutcomeKind::Unknown, 'EPGP9999'];
        yield 'malformed error code is not echoed' => [400, self::error('<script>'), NavOutcomeKind::Rejected, 'unknown'];
        yield 'gateway failure has an unknown outcome' => [503, '', NavOutcomeKind::Unknown, 'http_503'];
        yield 'rate limit is retried' => [429, '', NavOutcomeKind::Transient, 'rate_limited'];
        yield 'rejected token is retried' => [401, '', NavOutcomeKind::Transient, 'authentication_failed'];
        yield 'unexpected client error is permanent' => [404, '', NavOutcomeKind::Rejected, 'http_404'];
        yield 'success without a valid id has an unknown outcome' => [200, self::success('not-an-id'), NavOutcomeKind::Unknown, 'invalid_response'];
        yield 'garbage body has an unknown outcome' => [200, 'not xml', NavOutcomeKind::Unknown, 'invalid_response'];
    }

    #[DataProvider('responseClassification')]
    public function test_create_responses_are_classified_by_what_is_known_about_the_outcome(int $status, string $body, NavOutcomeKind $kind, ?string $code): void
    {
        Http::fake([
            '*/auth/token' => Http::response($this->authResponse()),
            '*/receipt/create' => Http::response($body, $status),
        ]);

        $outcome = $this->client()->create($this->credentials(), $this->report(), 'Vendolum', 'req-1');

        $this->assertSame($kind, $outcome->kind);
        $this->assertSame($code, $outcome->code);
    }

    public function test_a_connection_failure_after_authentication_has_an_unknown_outcome(): void
    {
        Http::fake([
            '*/auth/token' => Http::response($this->authResponse()),
            '*/receipt/create' => fn () => throw new ConnectionException('timeout'),
        ]);

        $outcome = $this->client()->create($this->credentials(), $this->report(), 'Vendolum', 'req-1');

        $this->assertSame(NavOutcomeKind::Unknown, $outcome->kind);
        $this->assertSame('connection', $outcome->code);
    }

    public function test_a_generic_http_client_failure_has_an_unknown_outcome(): void
    {
        Http::fake([
            '*/auth/token' => Http::response($this->authResponse()),
            '*/receipt/create' => fn () => throw new HttpClientException('transport'),
        ]);

        $outcome = $this->client()->create($this->credentials(), $this->report(), 'Vendolum', 'req-1');

        $this->assertSame(NavOutcomeKind::Unknown, $outcome->kind);
        $this->assertSame('request_failed', $outcome->code);
    }

    public function test_a_programming_error_while_creating_is_not_swallowed_as_a_retryable_outcome(): void
    {
        Http::fake([
            '*/auth/token' => Http::response($this->authResponse()),
            '*/receipt/create' => fn () => throw new LogicException('bug'),
        ]);

        $this->expectException(LogicException::class);

        $this->client()->create($this->credentials(), $this->report(), 'Vendolum', 'req-1');
    }

    public function test_a_programming_error_while_listing_is_not_swallowed_as_an_unavailable_list(): void
    {
        Http::fake([
            '*/auth/token' => Http::response($this->authResponse()),
            '*/receipt/list' => fn () => throw new LogicException('bug'),
        ]);

        $this->expectException(LogicException::class);

        $this->client()->findExisting($this->credentials(), $this->report());
    }

    public function test_a_failed_authentication_is_retryable_and_never_sends_the_report(): void
    {
        Http::fake(['*/auth/token' => Http::response('', 500)]);

        $outcome = $this->client()->create($this->credentials(), $this->report(), 'Vendolum', 'req-1');

        $this->assertSame(NavOutcomeKind::Transient, $outcome->kind);
        Http::assertNotSent(fn (Request $request): bool => str_ends_with($request->url(), '/receipt/create'));
    }

    public function test_no_request_is_made_to_an_endpoint_outside_the_sandbox_allow_list(): void
    {
        foreach ([
            'https://receipt-if.enyugta.nav.gov.hu/v1',
            'http://bv-receipt-if.enyugta.nav.gov.hu/v1',
            'https://bv-receipt-if.enyugta.nav.gov.hu.evil.example/v1',
            'https://user@bv-receipt-if.enyugta.nav.gov.hu/v1',
            'https://bv-receipt-if.enyugta.nav.gov.hu:8443/v1',
            '',
        ] as $url) {
            config(['receipt-data.sandbox_base_url' => $url]);
            Http::fake();

            try {
                $this->client()->create($this->credentials(), $this->report(), 'Vendolum', 'req-1');
                $this->fail('The endpoint '.$url.' must be refused.');
            } catch (NavEndpointNotAllowed) {
                Http::assertNothingSent();
            }
        }
    }

    public function test_an_existing_matching_report_is_found_by_date_serial_counts_and_total(): void
    {
        Http::fake([
            '*/auth/token' => Http::response($this->authResponse()),
            '*/receipt/list' => Http::response($this->listResponse([
                ['12345678_20261204_1', '2026-12-04', 'FT-000001', 2, 2, 1270, 'RECORDED'],
                ['12345678_20261205_2', '2026-12-05', 'FT-000001', 2, 2, 1270, 'INVALIDATED'],
                ['12345678_20261205_3', '2026-12-05', 'FT-000001', 2, 2, 1270, 'RECORDED'],
            ])),
        ]);

        $outcome = $this->client()->findExisting($this->credentials(), $this->report());

        $this->assertSame(NavOutcomeKind::Found, $outcome->kind);
        $this->assertSame('12345678_20261205_3', $outcome->receiptId);
        Http::assertSent(function (Request $request): bool {
            if (! str_ends_with($request->url(), '/receipt/list')) {
                return false;
            }

            $xml = new SimpleXMLElement($request->body());
            $xml->registerXPathNamespace('r', self::NS);

            return $this->xpathValue($xml, '//r:from') === '2026-12-05'
                && $this->xpathValue($xml, '//r:to') === '2026-12-05'
                && $this->xpathValue($xml, '//r:taxPayerId') === '12345678'
                && $this->xpathValue($xml, '//r:paging/*[local-name()="pageSize"]') === '100';
        });
    }

    public function test_a_report_with_the_same_serial_but_different_data_is_a_conflict(): void
    {
        Http::fake([
            '*/auth/token' => Http::response($this->authResponse()),
            '*/receipt/list' => Http::response($this->listResponse([
                ['12345678_20261205_3', '2026-12-05', 'FT-000001', 2, 2, 999, 'RECORDED'],
            ])),
        ]);

        $this->assertSame(NavOutcomeKind::Conflict, $this->client()->findExisting($this->credentials(), $this->report())->kind);
    }

    /**
     * @return iterable<string, array{0: int|string, 1: NavOutcomeKind}>
     */
    public static function listedTotals(): iterable
    {
        yield 'two decimals' => ['1270.00', NavOutcomeKind::Found];
        yield 'one decimal' => ['1270.0', NavOutcomeKind::Found];
        yield 'no decimals' => ['1270', NavOutcomeKind::Found];
        yield 'integer' => [1270, NavOutcomeKind::Found];
        yield 'other amount' => ['1269.00', NavOutcomeKind::Conflict];
        yield 'fraction is not rounded to a match' => ['1270.50', NavOutcomeKind::Conflict];
        yield 'extra decimals' => ['1270.001', NavOutcomeKind::Conflict];
        yield 'exponent' => ['1.27E3', NavOutcomeKind::Conflict];
        yield 'thousands separator' => ['1,270.00', NavOutcomeKind::Conflict];
        yield 'text' => ['abc', NavOutcomeKind::Conflict];
        yield 'too many digits' => ['12700000000000000000', NavOutcomeKind::Conflict];
    }

    #[DataProvider('listedTotals')]
    public function test_the_listed_total_is_compared_as_a_strict_whole_amount_without_floating_point(int|string $total, NavOutcomeKind $kind): void
    {
        Http::fake([
            '*/auth/token' => Http::response($this->authResponse()),
            '*/receipt/list' => Http::response($this->listResponse([
                ['12345678_20261205_3', '2026-12-05', 'FT-000001', 2, 2, $total, 'RECORDED'],
            ])),
        ]);

        $this->assertSame($kind, $this->client()->findExisting($this->credentials(), $this->report())->kind);
    }

    public function test_an_unrelated_or_empty_list_means_the_report_is_not_there(): void
    {
        Http::fake([
            '*/auth/token' => Http::response($this->authResponse()),
            '*/receipt/list' => Http::response($this->listResponse([
                ['12345678_20261205_3', '2026-12-05', 'FT-000900', 1, 0, 100, 'RECORDED'],
            ])),
        ]);

        $this->assertSame(NavOutcomeKind::NotFound, $this->client()->findExisting($this->credentials(), $this->report())->kind);
    }

    public function test_a_list_longer_than_the_page_limit_is_retryable_and_never_claims_the_report_is_missing(): void
    {
        $page = str_replace(
            '<totalRowCount>1</totalRowCount>',
            '<totalRowCount>999999</totalRowCount>',
            $this->listResponse([['12345678_20261205_3', '2026-12-05', 'FT-000900', 1, 0, 100, 'RECORDED']]),
        );
        Http::fake([
            '*/auth/token' => Http::response($this->authResponse()),
            '*/receipt/list' => Http::response($page),
        ]);

        $outcome = $this->client()->findExisting($this->credentials(), $this->report());

        $this->assertSame(NavOutcomeKind::Transient, $outcome->kind);
        $this->assertSame('list_incomplete', $outcome->code);
    }

    public function test_an_unavailable_list_is_retryable_and_never_claims_the_report_is_missing(): void
    {
        Http::fake([
            '*/auth/token' => Http::response($this->authResponse()),
            '*/receipt/list' => Http::response('', 503),
        ]);

        $this->assertSame(NavOutcomeKind::Transient, $this->client()->findExisting($this->credentials(), $this->report())->kind);
    }

    private function client(): NavReceiptClient
    {
        return new NavReceiptClient($this->app->make(NavReceiptAuthToken::class));
    }

    private function report(): ReceiptDataReport
    {
        return new ReceiptDataReport(
            CarbonImmutable::parse('2026-12-05', 'Europe/Budapest'),
            'HUF',
            'FT-000001',
            [
                ['vat' => '27%', 'sale_minor' => 3810, 'modifying_minor' => -2540],
                ['vat' => 'AAM', 'sale_minor' => 0, 'modifying_minor' => 0],
            ],
            1270,
            2,
            2,
        );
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

    private function createResponse(string $id): string
    {
        return self::success($id);
    }

    private static function success(string $id): string
    {
        return '<CreateReceiptResponse xmlns="http://schemas.nav.gov.hu/NTCA/1.0/receipt"><resultCode>SUCCESS</resultCode><id>'.$id.'</id></CreateReceiptResponse>';
    }

    private static function error(string $code): string
    {
        return '<GeneralErrorResponse><resultCode>ERROR</resultCode><errorCode>'.htmlspecialchars($code, ENT_XML1).'</errorCode></GeneralErrorResponse>';
    }

    /**
     * @param  list<array{0: string, 1: string, 2: string, 3: int, 4: int, 5: int|string, 6: string}>  $receipts
     */
    private function listResponse(array $receipts): string
    {
        $items = '';

        foreach ($receipts as [$id, $date, $serial, $sales, $modifications, $total, $status]) {
            $items .= '<receipt><id>'.$id.'</id><applicableDate>'.$date.'</applicableDate><serialNumber>'.$serial.'</serialNumber>'
                .'<numberOfSaleDocument>'.$sales.'</numberOfSaleDocument><numberOfModifyingDocument>'.$modifications.'</numberOfModifyingDocument>'
                .'<totalAmount>'.$total.'</totalAmount><totalAmountInForint>'.$total.'</totalAmountInForint><status>'.$status.'</status></receipt>';
        }

        return '<ReceiptListResponse xmlns="http://schemas.nav.gov.hu/NTCA/1.0/receipt"><resultCode>SUCCESS</resultCode>'
            .'<paging><totalRowCount>'.count($receipts).'</totalRowCount></paging><result>'.$items.'</result></ReceiptListResponse>';
    }

    private function xpathValue(SimpleXMLElement $xml, string $path): string
    {
        $nodes = $this->xpathNodes($xml, $path);

        return $nodes === [] ? '' : (string) $nodes[0];
    }

    /**
     * @return list<SimpleXMLElement>
     */
    private function xpathNodes(SimpleXMLElement $xml, string $path): array
    {
        $nodes = $xml->xpath($path);

        return is_array($nodes) ? array_values($nodes) : [];
    }
}
