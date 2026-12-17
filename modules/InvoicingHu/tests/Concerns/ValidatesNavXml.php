<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Tests\Concerns;

use DOMDocument;
use DOMXPath;

trait ValidatesNavXml
{
    protected function schemaPath(): string
    {
        return __DIR__.'/../Nav/Xml/schema/nav-online-invoice.xsd';
    }

    protected function assertValidNavXml(string $xml): void
    {
        $this->assertValidInvoiceData($xml);
    }

    protected function assertValidInvoiceData(string $xml): void
    {
        $messages = $this->schemaErrors($xml);

        $this->assertSame([], $messages, implode("\n", $messages));
    }

    /**
     * @return list<string>
     */
    protected function schemaErrors(string $xml): array
    {
        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();

        $document = new DOMDocument;
        $valid = $document->loadXML($xml, LIBXML_NONET) && $document->schemaValidate($this->schemaPath());
        $messages = [];

        foreach (libxml_get_errors() as $error) {
            $messages[] = trim($error->message);
        }

        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (! $valid && $messages === []) {
            $messages[] = 'The document is not valid.';
        }

        return $messages;
    }

    protected function normalisedXml(string $xml): string
    {
        $document = new DOMDocument;
        $document->preserveWhiteSpace = false;
        $document->formatOutput = true;
        $document->loadXML($xml, LIBXML_NONET);

        return (string) $document->saveXML();
    }

    protected function xpath(string $xml): DOMXPath
    {
        $document = new DOMDocument;
        $document->loadXML($xml, LIBXML_NONET);
        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('d', 'http://schemas.nav.gov.hu/OSA/3.0/data');
        $xpath->registerNamespace('b', 'http://schemas.nav.gov.hu/OSA/3.0/base');

        return $xpath;
    }

    protected function xpathInt(DOMXPath $xpath, string $expression): int
    {
        $result = $xpath->evaluate($expression);

        return is_numeric($result) ? (int) $result : -1;
    }
}
