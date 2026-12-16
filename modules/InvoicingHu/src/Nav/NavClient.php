<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Nav;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use FountainTrade\Invoicing\Contracts\NavEnvironment;
use FountainTrade\Invoicing\Contracts\NavTechnicalUserCredentials;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use SimpleXMLElement;
use Throwable;
use XMLWriter;

final readonly class NavClient
{
    private const int TIMEOUT_SECONDS = 15;

    private const int CONNECT_TIMEOUT_SECONDS = 5;

    private const int MAX_RESPONSE_BYTES = 1048576;

    public function __construct(private NavSoftware $software) {}

    public function tokenExchange(NavEnvironment $environment, NavTechnicalUserCredentials $credentials): NavTokenResult
    {
        $requestId = NavRequestSigner::requestId();

        if (! $credentials->configured()) {
            return new NavTokenResult($this->missing($requestId));
        }

        $xml = $this->send($environment, 'tokenExchange', 'TokenExchangeRequest', $credentials, $requestId);

        if ($xml === null) {
            return new NavTokenResult($this->unreachable($requestId));
        }

        [$call, $document] = $xml;

        if (! $call->succeeded() || $document === null) {
            return new NavTokenResult($call);
        }

        $token = $this->decryptToken($document, (string) $credentials->secret('exchange_key'));

        if ($token === null) {
            return new NavTokenResult(new NavCallResult(NavCallOutcome::Rejected, $requestId, 'INVALID_EXCHANGE_TOKEN', $call->httpStatus));
        }

        return new NavTokenResult($call, new NavExchangeToken($token));
    }

    public function queryTaxpayer(NavEnvironment $environment, NavTechnicalUserCredentials $credentials, string $taxNumber): NavTaxpayerResult
    {
        $requestId = NavRequestSigner::requestId();

        if (! $credentials->configured()) {
            return new NavTaxpayerResult($this->missing($requestId));
        }

        $xml = $this->send(
            $environment,
            'queryTaxpayer',
            'QueryTaxpayerRequest',
            $credentials,
            $requestId,
            static function (XMLWriter $writer) use ($taxNumber): void {
                $writer->writeElement('taxNumber', $taxNumber);
            },
        );

        if ($xml === null) {
            return new NavTaxpayerResult($this->unreachable($requestId));
        }

        [$call, $document] = $xml;

        if (! $call->succeeded() || $document === null) {
            return new NavTaxpayerResult($call);
        }

        $validity = $this->first($document, 'taxpayerValidity');
        $name = $this->first($document, 'taxpayerName');

        return new NavTaxpayerResult(
            $call,
            $validity === null ? null : $validity === 'true',
            $name === null || $name === '' ? null : $name,
        );
    }

    /**
     * @return array{0: NavCallResult, 1: SimpleXMLElement|null}|null
     */
    private function send(
        NavEnvironment $environment,
        string $operation,
        string $rootElement,
        NavTechnicalUserCredentials $credentials,
        string $requestId,
        ?Closure $body = null,
    ): ?array {
        $endpoint = NavEndpoint::for($environment);
        $url = $endpoint->url($operation);
        $this->software->assertUsable($environment);
        $payload = NavRequestXml::build(
            $rootElement,
            $credentials,
            $this->software,
            $requestId,
            new DateTimeImmutable('now', new DateTimeZone('UTC')),
            $body,
        );

        try {
            $response = Http::accept('application/xml')
                ->withBody($payload, 'application/xml; charset=UTF-8')
                ->withOptions(['allow_redirects' => false])
                ->connectTimeout(self::CONNECT_TIMEOUT_SECONDS)
                ->timeout(self::TIMEOUT_SECONDS)
                ->post($url);
        } catch (Throwable) {
            return null;
        }

        return $this->interpret($response, $requestId);
    }

    /**
     * @return array{0: NavCallResult, 1: SimpleXMLElement|null}
     */
    private function interpret(Response $response, string $requestId): array
    {
        $status = $response->status();
        $document = $this->parse($response->body());
        $functionCode = $document === null ? null : $this->first($document, 'funcCode');

        if ($response->successful() && $document !== null && $functionCode === 'OK') {
            return [new NavCallResult(NavCallOutcome::Ok, $requestId, null, $status), $document];
        }

        $errorCode = $document === null ? null : $this->first($document, 'errorCode');
        $errorCode = is_string($errorCode) && preg_match('/^[A-Z_]{1,64}$/D', $errorCode) === 1 ? $errorCode : null;
        $outcome = NavErrorClassifier::classify($status, $errorCode);

        return [new NavCallResult($outcome, $requestId, $errorCode ?? 'HTTP_'.$status, $status), null];
    }

    private function parse(string $body): ?SimpleXMLElement
    {
        if ($body === '' || strlen($body) > self::MAX_RESPONSE_BYTES || stripos($body, '<!DOCTYPE') !== false || stripos($body, '<!ENTITY') !== false) {
            return null;
        }

        $previous = libxml_use_internal_errors(true);

        try {
            $document = simplexml_load_string($body, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOBLANKS);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        return $document instanceof SimpleXMLElement ? $document : null;
    }

    private function first(SimpleXMLElement $document, string $name): ?string
    {
        $nodes = $document->xpath('//*[local-name()="'.$name.'"]');

        if (! is_array($nodes) || $nodes === []) {
            return null;
        }

        return trim((string) $nodes[0]);
    }

    private function decryptToken(SimpleXMLElement $document, string $exchangeKey): ?string
    {
        $encoded = $this->first($document, 'encodedExchangeToken');

        if ($encoded === null || strlen($exchangeKey) !== 16) {
            return null;
        }

        $encrypted = base64_decode($encoded, true);

        if (! is_string($encrypted)) {
            return null;
        }

        $token = openssl_decrypt($encrypted, 'aes-128-ecb', $exchangeKey, OPENSSL_RAW_DATA);

        return is_string($token) && trim($token) !== '' ? trim($token) : null;
    }

    private function missing(string $requestId): NavCallResult
    {
        return new NavCallResult(NavCallOutcome::Halted, $requestId, 'CREDENTIALS_MISSING');
    }

    private function unreachable(string $requestId): NavCallResult
    {
        return new NavCallResult(NavCallOutcome::RetryLater, $requestId, 'UNREACHABLE');
    }
}
