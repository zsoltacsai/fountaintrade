<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Nav;

use Closure;
use DateTimeImmutable;
use FountainTrade\Invoicing\Contracts\NavTechnicalUserCredentials;
use XMLWriter;

final class NavRequestXml
{
    private const string API_NAMESPACE = 'http://schemas.nav.gov.hu/OSA/3.0/api';

    private const string COMMON_NAMESPACE = 'http://schemas.nav.gov.hu/NTCA/1.0/common';

    /**
     * @param  list<array{operation: string, content: string}>  $signedInvoices
     */
    public static function build(
        string $rootElement,
        NavTechnicalUserCredentials $credentials,
        NavSoftware $software,
        string $requestId,
        DateTimeImmutable $timestamp,
        ?Closure $body = null,
        array $signedInvoices = [],
    ): string {
        $writer = new XMLWriter;
        $writer->openMemory();
        $writer->startDocument('1.0', 'UTF-8');
        $writer->startElement($rootElement);
        $writer->writeAttribute('xmlns', self::API_NAMESPACE);
        $writer->writeAttribute('xmlns:common', self::COMMON_NAMESPACE);
        $writer->startElement('common:header');
        $writer->writeElement('common:requestId', $requestId);
        $writer->writeElement('common:timestamp', NavRequestSigner::headerTimestamp($timestamp));
        $writer->writeElement('common:requestVersion', '3.0');
        $writer->writeElement('common:headerVersion', '1.0');
        $writer->endElement();
        $writer->startElement('common:user');
        $writer->writeElement('common:login', (string) $credentials->secret('login'));
        self::crypto($writer, 'common:passwordHash', NavRequestSigner::passwordHash((string) $credentials->secret('password')), 'SHA-512');
        $writer->writeElement('common:taxNumber', (string) $credentials->secret('tax_number'));
        self::crypto($writer, 'common:requestSignature', NavRequestSigner::requestSignature($requestId, $timestamp, (string) $credentials->secret('signing_key'), $signedInvoices), 'SHA3-512');
        $writer->endElement();
        self::software($writer, $software);

        if ($body !== null) {
            $body($writer);
        }

        $writer->endElement();
        $writer->endDocument();

        return $writer->outputMemory();
    }

    private static function software(XMLWriter $writer, NavSoftware $software): void
    {
        $writer->startElement('software');
        $writer->writeElement('softwareId', $software->id);
        $writer->writeElement('softwareName', $software->name);
        $writer->writeElement('softwareOperation', $software->operation);
        $writer->writeElement('softwareMainVersion', $software->mainVersion);
        $writer->writeElement('softwareDevName', $software->devName);
        $writer->writeElement('softwareDevContact', $software->devContact);

        if ($software->countryCode !== null) {
            $writer->writeElement('softwareDevCountryCode', $software->countryCode);
        }

        if ($software->taxNumber !== null) {
            $writer->writeElement('softwareDevTaxNumber', $software->taxNumber);
        }

        $writer->endElement();
    }

    private static function crypto(XMLWriter $writer, string $name, string $value, string $cryptoType): void
    {
        $writer->startElement($name);
        $writer->writeAttribute('cryptoType', $cryptoType);
        $writer->text($value);
        $writer->endElement();
    }
}
