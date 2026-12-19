<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Services;

use DateTimeImmutable;
use DateTimeZone;
use FountainTrade\Invoicing\Contracts\NavTechnicalUserCredentials;
use FountainTrade\ReceiptData\Contracts\NavEnvironment;
use Illuminate\Support\Facades\Http;
use Throwable;
use XMLWriter;

final readonly class NavReceiptAuthToken
{
    public function verify(NavTechnicalUserCredentials $credentials): bool
    {
        return $this->authenticate($credentials) !== null;
    }

    public function authenticate(NavTechnicalUserCredentials $credentials, NavEnvironment $environment = NavEnvironment::Sandbox, bool $verification = false): ?NavReceiptAccessToken
    {
        $taxpayerId = NavTaxpayerId::fromCredentials($credentials);

        if (! $credentials->configured() || $taxpayerId === null) {
            return null;
        }

        try {
            $timestamp = new DateTimeImmutable('now', new DateTimeZone('UTC'));
            $requestId = 'FT'.strtoupper(bin2hex(random_bytes(12)));
            $response = Http::accept('application/xml')
                ->withoutRedirecting()
                ->withBody($this->requestXml($credentials, $taxpayerId, $requestId, $timestamp), 'application/xml')
                ->timeout(15)
                ->post(NavReceiptEndpoint::url('auth/token', $environment, $verification));

            if (! $response->successful()) {
                return null;
            }

            $xml = $this->parseXml($response->body());

            if (! $xml instanceof \SimpleXMLElement) {
                return null;
            }

            $token = $xml->xpath('//*[local-name()="token"]')[0] ?? null;
            $validTo = $xml->xpath('//*[local-name()="validTo"]')[0] ?? null;

            if (! $token instanceof \SimpleXMLElement
                || trim((string) $token) === ''
                || ! $validTo instanceof \SimpleXMLElement
            ) {
                return null;
            }

            $expiresAt = new DateTimeImmutable((string) $validTo);

            return $expiresAt > new DateTimeImmutable('now', new DateTimeZone('UTC'))
                ? new NavReceiptAccessToken(trim((string) $token), $expiresAt)
                : null;
        } catch (Throwable) {
            return null;
        }
    }

    private function requestXml(
        NavTechnicalUserCredentials $credentials,
        string $taxpayerId,
        string $requestId,
        DateTimeImmutable $timestamp,
    ): string {
        $writer = new XMLWriter;
        $writer->openMemory();
        $writer->startDocument('1.0', 'UTF-8');
        $writer->startElement('AuthTokenRequest');
        $writer->writeAttribute('xmlns', 'http://schemas.nav.gov.hu/NTCA/1.0/receipt');
        $writer->writeAttribute('xmlns:auth', 'http://schemas.nav.gov.hu/NTCA/2.0/common/authservice');
        $writer->writeAttribute('xmlns:srv', 'http://schemas.nav.gov.hu/NTCA/2.0/common/service');
        $writer->startElement('srv:context');
        $this->element($writer, 'srv:requestId', $requestId);
        $this->element($writer, 'srv:timestamp', $timestamp->format('Y-m-d\TH:i:s.v\Z'));
        $writer->endElement();
        $writer->startElement('auth:auth');
        $this->element($writer, 'auth:login', (string) $credentials->secret('login'));
        $this->cryptoElement(
            $writer,
            'auth:passwordHash',
            strtoupper(hash('sha512', (string) $credentials->secret('password'))),
            'SHA-512',
        );
        $this->element($writer, 'auth:taxNumber', $taxpayerId);
        $signature = strtoupper(hash(
            'sha3-512',
            $requestId.$timestamp->format('YmdHis').(string) $credentials->secret('signing_key'),
        ));
        $this->cryptoElement($writer, 'auth:requestSignature', $signature, 'SHA3-512');
        $writer->endElement();
        $this->element($writer, 'auth:requestVersion', '1.0');
        $this->element($writer, 'auth:headerVersion', '1.0');
        $writer->endElement();
        $writer->endDocument();

        return $writer->outputMemory();
    }

    private function element(XMLWriter $writer, string $name, string $value): void
    {
        $writer->writeElement($name, $value);
    }

    private function cryptoElement(XMLWriter $writer, string $name, string $value, string $cryptoType): void
    {
        $writer->startElement($name);
        $writer->writeAttribute('cryptoType', $cryptoType);
        $writer->text($value);
        $writer->endElement();
    }

    private function parseXml(string $body): ?\SimpleXMLElement
    {
        $previous = libxml_use_internal_errors(true);

        try {
            $xml = simplexml_load_string($body, \SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOBLANKS);

            return $xml instanceof \SimpleXMLElement ? $xml : null;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }
}
