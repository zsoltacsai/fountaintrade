<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingSzamlazz\Services;

use DOMDocument;
use FountainTrade\Core\Contracts\Vat\VatRateResolver;
use FountainTrade\Invoicing\Contracts\InvoiceData;
use FountainTrade\Invoicing\Contracts\InvoiceLineData;
use FountainTrade\InvoicingSzamlazz\Exceptions\UnsupportedInvoiceData;

final class AgentXmlMapper
{
    public function __construct(private readonly VatRateResolver $rates) {}

    public function mapReconcile(?string $invoiceNumber, string $operationKey, string $agentKey): string
    {
        $document = new DOMDocument('1.0', 'UTF-8');
        $root = $document->createElementNS('http://www.szamlazz.hu/xmlszamlaxml', 'xmlszamlaxml');
        $root->setAttributeNS('http://www.w3.org/2001/XMLSchema-instance', 'xsi:schemaLocation', 'http://www.szamlazz.hu/xmlszamlaxml https://www.szamlazz.hu/szamla/docs/xsds/agentxml/xmlszamlaxml.xsd');
        $document->appendChild($root);
        foreach (array_filter(['szamlaagentkulcs' => $agentKey, 'szamlaszam' => $invoiceNumber, 'szamlaKulsoAzon' => $operationKey], static fn (?string $value): bool => $value !== null) as $name => $value) {
            $element = $document->createElementNS('http://www.szamlazz.hu/xmlszamlaxml', $name);
            $element->appendChild($document->createTextNode($value));
            $root->appendChild($element);
        }

        return $document->saveXML() ?: throw new UnsupportedInvoiceData('xml_encoding');
    }

    public function mapPdfQuery(string $invoiceNumber, string $agentKey): string
    {
        $document = new DOMDocument('1.0', 'UTF-8');
        $namespace = 'http://www.szamlazz.hu/xmlszamlapdf';
        $root = $document->createElementNS($namespace, 'xmlszamlapdf');
        $root->setAttributeNS('http://www.w3.org/2001/XMLSchema-instance', 'xsi:schemaLocation', $namespace.' https://www.szamlazz.hu/szamla/docs/xsds/agentpdf/xmlszamlapdf.xsd');
        $document->appendChild($root);

        foreach (['szamlaagentkulcs' => $agentKey, 'szamlaszam' => $invoiceNumber, 'valaszVerzio' => '1'] as $name => $value) {
            $element = $document->createElementNS($namespace, $name);
            $element->appendChild($document->createTextNode($value));
            $root->appendChild($element);
        }

        return $document->saveXML() ?: throw new UnsupportedInvoiceData('xml_encoding');
    }

    public function mapIssue(InvoiceData $invoice, string $operationKey, string $agentKey, string $invoicePrefix): string
    {
        $this->assertIssueable($invoice);
        $invoicePrefix = strtoupper(trim($invoicePrefix));
        if (preg_match('/^[A-Z0-9]{1,5}$/', $invoicePrefix) !== 1) {
            throw new UnsupportedInvoiceData('invoice_prefix');
        }
        $seller = $invoice->seller;
        $fields = [
            'beallitasok' => ['szamlaagentkulcs' => $agentKey, 'eszamla' => 'false', 'szamlaLetoltes' => 'false', 'szamlaKulsoAzon' => $operationKey],
            'fejlec' => [
                'keltDatum' => ($invoice->invoiceDate ?? $invoice->fulfillmentDate)->format('Y-m-d'), 'teljesitesDatum' => $invoice->fulfillmentDate->format('Y-m-d'),
                'fizetesiHataridoDatum' => $invoice->dueDate->format('Y-m-d'), 'fizmod' => self::paymentMethod($invoice->paymentMethod),
                'penznem' => 'HUF', 'szamlaNyelve' => self::language($invoice->languageCode), 'megjegyzes' => $invoice->note ?? '', 'szamlaszamElotag' => $invoicePrefix,
            ],
            'elado' => ['bank' => $seller->bankName ?? '', 'bankszamlaszam' => $seller->bankAccount ?? ''],
            'vevo' => ['nev' => $invoice->buyerName, 'orszag' => 'HU', 'irsz' => $invoice->buyerPostalCode, 'telepules' => $invoice->buyerCity, 'cim' => $invoice->buyerAddressLine, 'adoszam' => $invoice->buyerTaxNumber ?? ''],
            'tetelek' => [],
        ];
        foreach ($invoice->lines as $line) {
            $fields['tetelek'][] = self::lineFields($line, $invoice, $this->rates);
        }

        return $this->document('xmlszamla', $fields);
    }

    public function assertIssueable(InvoiceData $invoice): void
    {
        $missing = [];
        if ($invoice->buyerPostalCode === null || $invoice->buyerCity === null || $invoice->buyerAddressLine === null || $invoice->buyerStreet === null || $invoice->buyerHouseNumber === null || $invoice->buyerCountryCode !== 'HU') {
            $missing[] = 'buyer_address';
        }
        if ($invoice->seller === null) {
            $missing[] = 'seller_snapshot';
        }
        if ($invoice->seller !== null && ($invoice->seller->countryCode !== 'HU' || $invoice->seller->taxNumber === null)) {
            $missing[] = 'seller_snapshot';
        }
        if ($invoice->currencyCode !== 'HUF') {
            $missing[] = 'exchange_rate_source';
        }
        if ($invoice->fulfillmentDate === null || $invoice->dueDate === null) {
            $missing[] = 'invoice_dates';
        }
        if ($invoice->paymentMethod === null || ! in_array($invoice->paymentMethod, ['transfer', 'cash', 'card'], true)) {
            $missing[] = 'payment_method';
        }
        if ($invoice->languageCode === null || ! in_array($invoice->languageCode, ['hu', 'en'], true)) {
            $missing[] = 'language';
        }
        if ($invoice->lines === []) {
            $missing[] = 'invoice_lines';
        }
        foreach ($invoice->lines as $line) {
            if ($line->unit === null || $line->unit === '' || self::mappedVat($line, $invoice, $this->rates) === null) {
                $missing[] = 'provider_vat_code_or_unit';
                break;
            }
        }
        foreach ($invoice->lines as $line) {
            if (! preg_match('/^\d+(?:\.\d+)?$/', $line->quantity) || (float) $line->quantity <= 0 || $line->netTotal + $line->vatTotal !== $line->grossTotal) {
                $missing[] = 'line_quantity_or_totals';
                break;
            }
        }
        if ($missing !== []) {
            throw new UnsupportedInvoiceData(implode(',', array_unique($missing)));
        }
    }

    private static function mappedVat(InvoiceLineData $line, InvoiceData $invoice, VatRateResolver $rates): ?string
    {
        $effectiveDate = $invoice->invoiceDate ?? $invoice->fulfillmentDate;
        if ($effectiveDate === null || ! in_array($line->vatRateCode, ['standard', 'reduced_1', 'reduced_2', 'aam', 'tam'], true)) {
            return null;
        }
        $rate = $rates->find('HU', $line->vatRateCode, $effectiveDate);
        if ($rate === null || $rate->countryCode !== 'HU' || $rate->rateBasisPoints !== $line->vatRateBasisPoints) {
            return null;
        }

        return match ([$line->vatRateCode, $rate->rateBasisPoints]) {
            ['standard', 2700] => '27', ['reduced_1', 1800] => '18', ['reduced_2', 500] => '5', ['aam', 0] => 'AAM', ['tam', 0] => 'TAM', default => null,
        };
    }

    private static function paymentMethod(?string $method): string
    {
        return match ($method) {
            'transfer' => 'Átutalás', 'cash' => 'Készpénz', 'card' => 'Bankkártya', default => throw new UnsupportedInvoiceData('payment_method')
        };
    }

    private static function language(?string $language): string
    {
        return match ($language) {
            'hu', 'en' => $language, default => throw new UnsupportedInvoiceData('language')
        };
    }

    /** @return array<string, string> */
    private static function lineFields(InvoiceLineData $line, InvoiceData $invoice, VatRateResolver $rates): array
    {
        $vat = self::mappedVat($line, $invoice, $rates) ?? throw new UnsupportedInvoiceData('vat_code');

        return ['megnevezes' => $line->description, 'mennyiseg' => $line->quantity, 'mennyisegiEgyseg' => $line->unit ?? '', 'nettoEgysegar' => (string) $line->unitPriceNet, 'afakulcs' => $vat, 'nettoErtek' => (string) $line->netTotal, 'afaErtek' => (string) $line->vatTotal, 'bruttoErtek' => (string) $line->grossTotal];
    }

    /** @param array<string, array<array-key, string|array<string, string>>> $sections */
    private function document(string $rootName, array $sections): string
    {
        $document = new DOMDocument('1.0', 'UTF-8');
        $root = $document->createElementNS('http://www.szamlazz.hu/xmlszamla', $rootName);
        $root->setAttributeNS('http://www.w3.org/2001/XMLSchema-instance', 'xsi:schemaLocation', 'http://www.szamlazz.hu/xmlszamla https://www.szamlazz.hu/szamla/docs/xsds/agent/xmlszamla.xsd');
        $document->appendChild($root);

        foreach ($sections as $sectionName => $fields) {
            $section = $document->createElementNS('http://www.szamlazz.hu/xmlszamla', $sectionName);
            $root->appendChild($section);

            if ($sectionName === 'tetelek') {
                foreach ($fields as $itemData) {
                    $item = $document->createElementNS('http://www.szamlazz.hu/xmlszamla', 'tetel');
                    $section->appendChild($item);

                    if (! is_array($itemData)) {
                        throw new UnsupportedInvoiceData('xml_field');
                    }

                    foreach ($itemData as $name => $text) {
                        $node = $document->createElementNS('http://www.szamlazz.hu/xmlszamla', $name);
                        $node->appendChild($document->createTextNode($text));
                        $item->appendChild($node);
                    }
                }

                continue;
            }

            foreach ($fields as $fieldName => $value) {
                if (! is_string($value)) {
                    throw new UnsupportedInvoiceData('xml_field');
                }
                $element = $document->createElementNS('http://www.szamlazz.hu/xmlszamla', $fieldName);
                $element->appendChild($document->createTextNode($value));
                $section->appendChild($element);
            }
        }

        return $document->saveXML() ?: throw new UnsupportedInvoiceData('xml_encoding');
    }
}
