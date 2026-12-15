<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingNavIncoming\Services;

use DateTimeImmutable;
use DateTimeZone;
use FountainTrade\Invoicing\Contracts\NavTechnicalUserCredentials;
use Illuminate\Support\Facades\Http;
use Throwable;
use XMLWriter;

final readonly class NavOnlineInvoiceTokenExchange
{
    public function verify(NavTechnicalUserCredentials $credentials): bool
    {
        if (! $credentials->configured()) {
            return false;
        }

        $exchangeKey = $credentials->secret('exchange_key');

        if (! is_string($exchangeKey) || strlen($exchangeKey) !== 16) {
            return false;
        }

        try {
            $timestamp = new DateTimeImmutable('now', new DateTimeZone('UTC'));
            $requestId = 'FT'.strtoupper(bin2hex(random_bytes(12)));
            $response = Http::accept('application/xml')
                ->withBody($this->requestXml($credentials, $requestId, $timestamp), 'application/xml')
                ->withOptions(['allow_redirects' => false])
                ->timeout(15)
                ->post(config('invoicing-nav-incoming.sandbox_url'));

            if (! $response->successful()) {
                return false;
            }

            $xml = simplexml_load_string($response->body(), \SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOBLANKS);

            if (! $xml instanceof \SimpleXMLElement) {
                return false;
            }

            $functionCode = $xml->xpath('//*[local-name()="funcCode"]')[0] ?? null;
            $encodedToken = $xml->xpath('//*[local-name()="encodedExchangeToken"]')[0] ?? null;

            if ((string) $functionCode !== 'OK' || ! $encodedToken instanceof \SimpleXMLElement) {
                return false;
            }

            $encryptedToken = base64_decode((string) $encodedToken, true);

            if (! is_string($encryptedToken)) {
                return false;
            }

            $token = openssl_decrypt($encryptedToken, 'aes-128-ecb', $exchangeKey, OPENSSL_RAW_DATA);

            return is_string($token) && trim($token) !== '';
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
        $writer->startElement('TokenExchangeRequest');
        $writer->writeAttribute('xmlns', 'http://schemas.nav.gov.hu/OSA/3.0/api');
        $writer->writeAttribute('xmlns:common', 'http://schemas.nav.gov.hu/NTCA/1.0/common');
        $writer->startElement('common:header');
        $this->element($writer, 'common:requestId', $requestId);
        $this->element($writer, 'common:timestamp', $timestamp->format('Y-m-d\TH:i:s.v\Z'));
        $this->element($writer, 'common:requestVersion', '3.0');
        $this->element($writer, 'common:headerVersion', '1.0');
        $writer->endElement();
        $writer->startElement('common:user');
        $this->element($writer, 'common:login', (string) $credentials->secret('login'));
        $this->cryptoElement(
            $writer,
            'common:passwordHash',
            strtoupper(hash('sha512', (string) $credentials->secret('password'))),
            'SHA-512',
        );
        $this->element($writer, 'common:taxNumber', (string) $credentials->secret('tax_number'));
        $signature = strtoupper(hash(
            'sha3-512',
            $requestId.$timestamp->format('YmdHis').(string) $credentials->secret('signing_key'),
        ));
        $this->cryptoElement($writer, 'common:requestSignature', $signature, 'SHA3-512');
        $writer->endElement();
        $writer->startElement('software');
        $software = config('invoicing.nav.software');
        $this->element($writer, 'softwareId', (string) $software['id']);
        $this->element($writer, 'softwareName', (string) $software['name']);
        $this->element($writer, 'softwareOperation', (string) $software['operation']);
        $this->element($writer, 'softwareMainVersion', (string) $software['main_version']);
        $this->element($writer, 'softwareDevName', (string) $software['dev_name']);
        $this->element($writer, 'softwareDevContact', (string) $software['dev_contact']);
        $writer->endElement();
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
