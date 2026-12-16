<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Tests\Fakes;

use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use SimpleXMLElement;

final class FakeNavOnlineInvoice
{
    public const string TEST_HOST = 'api-test.onlineszamla.nav.gov.hu';

    public const string PRODUCTION_HOST = 'api.onlineszamla.nav.gov.hu';

    public const string TOKEN = 'TKN0123456789ABCDEF';

    /**
     * @var list<array{host: string, path: string, operation: string, login: string, requestId: string, softwareId: string, body: string}>
     */
    public array $requests = [];

    public bool $unreachable = false;

    public ?string $forcedError = null;

    public int $forcedStatus = 200;

    public ?string $forcedBody = null;

    public ?Closure $beforeResponse = null;

    /**
     * @param  array<string, array{password: string, signing_key: string, exchange_key: string, tax_number: string}>  $accounts
     */
    public function __construct(private readonly array $accounts) {}

    /**
     * @param  array<string, array{password: string, signing_key: string, exchange_key: string, tax_number: string}>  $accounts
     */
    public static function register(array $accounts): self
    {
        $fake = new self($accounts);

        Http::fake([
            self::TEST_HOST.'/*' => $fake->respond(...),
            self::PRODUCTION_HOST.'/*' => $fake->respond(...),
        ]);

        return $fake;
    }

    public function respond(Request $request): mixed
    {
        if ($this->unreachable) {
            throw new ConnectionException('connection refused');
        }

        $document = simplexml_load_string($request->body());
        $login = $document === false ? '' : $this->first($document, 'login');
        $softwareId = $document === false ? '' : $this->first($document, 'softwareId');
        $requestId = $document === false ? '' : $this->first($document, 'requestId');
        $operation = basename((string) parse_url($request->url(), PHP_URL_PATH));
        $this->requests[] = [
            'host' => (string) parse_url($request->url(), PHP_URL_HOST),
            'path' => (string) parse_url($request->url(), PHP_URL_PATH),
            'operation' => $operation,
            'login' => $login,
            'requestId' => $requestId,
            'softwareId' => $softwareId,
            'body' => $request->body(),
        ];

        if ($this->beforeResponse !== null) {
            ($this->beforeResponse)();
        }

        if ($this->forcedBody !== null) {
            return Http::response($this->forcedBody, $this->forcedStatus, ['Content-Type' => 'application/xml']);
        }

        if ($this->forcedError !== null) {
            return $this->error($this->forcedError, $this->forcedStatus);
        }

        if ($document === false) {
            return $this->error('INVALID_REQUEST', 400);
        }

        return $this->authenticated($document, $operation, $requestId);
    }

    private function authenticated(SimpleXMLElement $document, string $operation, string $requestId): mixed
    {
        $account = $this->accounts[$this->first($document, 'login')] ?? null;

        if ($account === null || strtoupper(hash('sha512', $account['password'])) !== $this->first($document, 'passwordHash')) {
            return $this->error('INVALID_SECURITY_USER', 401);
        }

        $timestamp = $this->first($document, 'timestamp');
        $compact = preg_replace('/[-:T]/', '', substr($timestamp, 0, 19));
        $expected = strtoupper(hash('sha3-512', $requestId.$compact.$account['signing_key']));

        if ($expected !== $this->first($document, 'requestSignature')) {
            return $this->error('INVALID_REQUEST_SIGNATURE', 401);
        }

        if ($this->first($document, 'taxNumber') !== $account['tax_number'] || preg_match('/^[0-9A-Z\-]{18}$/D', $this->first($document, 'softwareId')) !== 1) {
            return $this->error('INVALID_REQUEST', 400);
        }

        return match ($operation) {
            'tokenExchange' => $this->tokenResponse($account['exchange_key'], $requestId),
            'queryTaxpayer' => $this->taxpayerResponse($requestId),
            default => $this->error('INVALID_REQUEST', 400),
        };
    }

    private function tokenResponse(string $exchangeKey, string $requestId): mixed
    {
        $encoded = base64_encode((string) openssl_encrypt(self::TOKEN, 'aes-128-ecb', $exchangeKey, OPENSSL_RAW_DATA));

        return $this->ok('TokenExchangeResponse', $requestId, '<encodedExchangeToken>'.$encoded.'</encodedExchangeToken><tokenValidityFrom>2026-12-16T10:00:00.000Z</tokenValidityFrom><tokenValidityTo>2026-12-16T10:05:00.000Z</tokenValidityTo>');
    }

    private function taxpayerResponse(string $requestId): mixed
    {
        return $this->ok('QueryTaxpayerResponse', $requestId, '<infoDate>2026-12-16T10:00:00.000Z</infoDate><taxpayerValidity>true</taxpayerValidity><taxpayerData><taxpayerName>Minta Kereskedelmi Kft.</taxpayerName><taxNumberDetail><taxpayerId>12345678</taxpayerId></taxNumberDetail></taxpayerData>');
    }

    private function ok(string $root, string $requestId, string $payload): mixed
    {
        $body = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<'.$root.' xmlns="http://schemas.nav.gov.hu/OSA/3.0/api" xmlns:common="http://schemas.nav.gov.hu/NTCA/1.0/common">'
            .'<common:header><common:requestId>'.$requestId.'</common:requestId><common:timestamp>2026-12-16T10:00:00.000Z</common:timestamp><common:requestVersion>3.0</common:requestVersion><common:headerVersion>1.0</common:headerVersion></common:header>'
            .'<common:result><common:funcCode>OK</common:funcCode></common:result>'
            .$payload
            .'</'.$root.'>';

        return Http::response($body, 200, ['Content-Type' => 'application/xml']);
    }

    private function error(string $code, int $status): mixed
    {
        $body = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<GeneralErrorResponse xmlns="http://schemas.nav.gov.hu/OSA/3.0/api" xmlns:common="http://schemas.nav.gov.hu/NTCA/1.0/common">'
            .'<common:header><common:requestId>x</common:requestId></common:header>'
            .'<common:result><common:funcCode>ERROR</common:funcCode><common:errorCode>'.$code.'</common:errorCode><common:message>fake NAV message</common:message></common:result>'
            .'</GeneralErrorResponse>';

        return Http::response($body, $status, ['Content-Type' => 'application/xml']);
    }

    private function first(SimpleXMLElement $document, string $name): string
    {
        $nodes = $document->xpath('//*[local-name()="'.$name.'"]');

        return is_array($nodes) && $nodes !== [] ? trim((string) $nodes[0]) : '';
    }
}
