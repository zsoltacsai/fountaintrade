<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingSzamlazz\Services;

use DOMDocument;
use FountainTrade\Invoicing\Contracts\InvoiceData;
use FountainTrade\InvoicingSzamlazz\Exceptions\UnsupportedInvoiceData;

final class AgentXmlMapper
{
    public function mapReconcile(?string $invoiceNumber, string $operationKey, string $agentKey): string
    {
        $header = $invoiceNumber === null ? [] : ['szamlaszam' => $invoiceNumber];

        return $this->document('xmlszamla', [
            'beallitasok' => ['szamlaagentkulcs' => $agentKey, 'valaszVerzio' => '2', 'szamlaKulsoAzon' => $operationKey],
            'fejlec' => $header,
        ]);
    }

    public function mapPdfQuery(string $invoiceNumber, string $agentKey): string
    {
        return $this->document('xmlszamla', [
            'beallitasok' => ['szamlaagentkulcs' => $agentKey, 'valaszVerzio' => '1'],
            'fejlec' => ['szamlaszam' => $invoiceNumber],
        ]);
    }

    public function assertIssueable(InvoiceData $invoice): void
    {
        $missing = [];

        if ($invoice->buyerPostalCode === null || $invoice->buyerCity === null || $invoice->buyerAddressLine === null) {
            $missing[] = 'buyer_address';
        }

        if ($invoice->seller === null) {
            $missing[] = 'seller_snapshot';
        }

        if ($invoice->currencyCode !== 'HUF') {
            $missing[] = 'exchange_rate_source';
        }

        foreach ($invoice->lines as $line) {
            if ($line->vatRateBasisPoints % 100 !== 0 || ! in_array($line->vatRateBasisPoints, [0, 500, 1800, 2700], true)) {
                $missing[] = 'provider_vat_code';
                break;
            }
        }

        foreach (['performance_date', 'buyer_address_components', 'line_unit', 'invoice_language', 'payment_terms_contract'] as $requiredField) {
            $missing[] = $requiredField;
        }

        throw new UnsupportedInvoiceData(implode(',', array_unique($missing)));
    }

    /** @param array<string, array<string, string>> $sections */
    private function document(string $rootName, array $sections): string
    {
        $document = new DOMDocument('1.0', 'UTF-8');
        $root = $document->createElementNS('http://www.szamlazz.hu/xmlszamla', $rootName);
        $root->setAttributeNS('http://www.w3.org/2001/XMLSchema-instance', 'xsi:schemaLocation', 'http://www.szamlazz.hu/xmlszamla https://www.szamlazz.hu/szamla/docs/xsds/agent/xmlszamla.xsd');
        $document->appendChild($root);

        foreach ($sections as $sectionName => $fields) {
            $section = $document->createElement($sectionName);
            $root->appendChild($section);

            foreach ($fields as $fieldName => $value) {
                $element = $document->createElement($fieldName);
                $element->appendChild($document->createTextNode($value));
                $section->appendChild($element);
            }
        }

        return $document->saveXML() ?: throw new UnsupportedInvoiceData('xml_encoding');
    }
}
