<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Services;

use DateTimeImmutable;
use DateTimeZone;
use FountainTrade\Invoicing\Contracts\NavTechnicalUserCredentials;
use Illuminate\Support\Facades\Http;
use Throwable;
use XMLWriter;

final readonly class NavReceiptAuthToken
{
    public function verify(NavTechnicalUserCredentials $credentials): bool
    {
        if (! $credentials->configured()) {
            return false;
        }

        try {
            $timestamp = new DateTimeImmutable('now', new DateTimeZone('UTC'));
            $requestId = 'FT'.strtoupper(bin2hex(random_bytes(12)));
            $response = Http::accept('application/xml')
                ->withBody($this->requestXml($credentials, $requestId, $timestamp), 'application/xml')
                ->timeout(15)
                ->post(rtrim((string) config('receipt-data.sandbox_base_url'), '/').'/auth/token');

            if (! $response->successful()) {
                return false;
            }

            $xml = simplexml_load_string($response->body(), \SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOBLANKS);

            if (! $xml instanceof \SimpleXMLElement) {
                return false;
            }

            $token = $xml->xpath('//*[local-name()="token"]')[0] ?? null;
            $validTo = $xml->xpath('//*[local-name()="validTo"]')[0] ?? null;

            return $token instanceof \SimpleXMLElement
                && trim((string) $token) !== ''
                && $validTo instanceof \SimpleXMLElement
                && new DateTimeImmutable((string) $validTo) > new DateTimeImmutable('now', new DateTimeZone('UTC'));
        } catch (Throwable) {
            return false;
        }
    }

    private function requestXml(
        NavTechnicalUserCredentials $credentials,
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
        $this->element($writer, 'auth:taxNumber', (string) $credentials->secret('tax_number'));
        $signature = strtoupper(hash(
            'sha3-512',
            $requestId.$timestamp->format('YmdHis').(string) $credentials->secret('signing_key'),
        ));
        $this->cryptoElement($writer, 'auth:requestSignature', $signature, 'SHA3-512');
        $writer->endElement();
        $this->element($writer, 'srv:requestVersion', '1.0');
        $this->element($writer, 'srv:headerVersion', '1.0');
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
}
