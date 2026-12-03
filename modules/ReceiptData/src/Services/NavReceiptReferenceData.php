<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Services;

use FountainTrade\Invoicing\Contracts\NavTechnicalUserCredentials;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use SimpleXMLElement;
use Throwable;
use XMLWriter;

final readonly class NavReceiptReferenceData
{
    public function __construct(private NavReceiptAuthToken $authToken) {}

    /**
     * @return list<array{name: string, valid_from: string, valid_to: ?string}>|null
     */
    public function vatCategories(NavTechnicalUserCredentials $credentials): ?array
    {
        $xml = $this->request($credentials, 'vat-category/list', 'VatCategoryRequest');

        if (! $xml instanceof SimpleXMLElement) {
            return null;
        }

        if ($this->nodes($xml, 'categories') === []) {
            return null;
        }

        $categories = [];

        foreach ($this->nodes($xml, 'category') as $node) {
            $name = $this->value($node, 'name');
            $validFrom = $this->value($node, 'validFrom');
            $validTo = $this->value($node, 'validTo');

            if ($name === null || $validFrom === null || ! $this->isDate($validFrom) || ($validTo !== null && ! $this->isDate($validTo))) {
                return null;
            }

            $categories[] = [
                'name' => $name,
                'valid_from' => $validFrom,
                'valid_to' => $validTo,
            ];
        }

        return $categories;
    }

    /**
     * @return list<string>|null
     */
    public function issuingSoftware(NavTechnicalUserCredentials $credentials): ?array
    {
        $xml = $this->request($credentials, 'issuing-software/list', 'IssuingSoftwareListRequest', [
            'taxPayerId' => $this->taxpayerId($credentials),
        ]);

        if (! $xml instanceof SimpleXMLElement) {
            return null;
        }

        if ($this->nodes($xml, 'issuingSoftwareList') === []) {
            return null;
        }

        $names = [];

        foreach ($this->nodes($xml, 'software') as $node) {
            $name = $this->value($node, 'name');

            if ($name === null) {
                return null;
            }

            $names[] = $name;
        }

        return array_values(array_unique($names));
    }

    public function registerIssuingSoftware(NavTechnicalUserCredentials $credentials, string $name): bool
    {
        if (! $this->validSoftwareName($name)) {
            return false;
        }

        $registered = $this->issuingSoftware($credentials);

        if ($registered === null) {
            return false;
        }

        if (in_array($name, $registered, true)) {
            return true;
        }

        return $this->request($credentials, 'issuing-software/create', 'CreateIssuingSoftwareRequest', [
            'taxPayerId' => $this->taxpayerId($credentials),
            'name' => $name,
        ]) instanceof SimpleXMLElement;
    }

    /**
     * @param  array<string, string|null>  $fields
     */
    private function request(
        NavTechnicalUserCredentials $credentials,
        string $path,
        string $root,
        array $fields = [],
    ): ?SimpleXMLElement {
        $taxpayerId = $this->taxpayerId($credentials);
        $token = $taxpayerId === null ? null : $this->authToken->authenticate($credentials);

        if ($token === null) {
            return null;
        }

        try {
            $response = Http::accept('application/xml')
                ->withHeaders(['Authorization' => $token->authorizationHeader()])
                ->withBody($this->requestXml($root, $fields), 'application/xml')
                ->timeout(15)
                ->post(rtrim((string) config('receipt-data.sandbox_base_url'), '/').'/'.$path);

            if (! $response->successful()) {
                return null;
            }

            $xml = $this->parseXml($response->body());

            if (! $xml instanceof SimpleXMLElement) {
                return null;
            }

            $resultCode = $this->value($xml, 'resultCode');

            return $resultCode === 'SUCCESS' ? $xml : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @param  array<string, string|null>  $fields
     */
    private function requestXml(string $root, array $fields): string
    {
        $writer = new XMLWriter;
        $writer->openMemory();
        $writer->startDocument('1.0', 'UTF-8');
        $writer->startElement($root);
        $writer->writeAttribute('xmlns', 'http://schemas.nav.gov.hu/NTCA/1.0/receipt');
        $writer->writeAttribute('xmlns:srv', 'http://schemas.nav.gov.hu/NTCA/2.0/common/service');
        $writer->startElement('srv:context');
        $this->element($writer, 'srv:requestId', (string) Str::uuid());
        $this->element($writer, 'srv:timestamp', now('UTC')->format('Y-m-d\TH:i:s.v\Z'));
        $writer->endElement();

        foreach ($fields as $name => $value) {
            if ($value !== null) {
                $this->element($writer, $name, $value);
            }
        }

        $writer->endElement();
        $writer->endDocument();

        return $writer->outputMemory();
    }

    private function element(XMLWriter $writer, string $name, string $value): void
    {
        $writer->writeElement($name, $value);
    }

    /**
     * @return list<SimpleXMLElement>
     */
    private function nodes(SimpleXMLElement $xml, string $name): array
    {
        $nodes = $xml->xpath('//*[local-name()="'.$name.'"]') ?: [];

        return array_values($nodes);
    }

    private function value(SimpleXMLElement $xml, string $name): ?string
    {
        $nodes = $xml->xpath('.//*[local-name()="'.$name.'"]') ?: [];
        $value = $nodes[0] ?? null;

        return $value instanceof SimpleXMLElement && trim((string) $value) !== '' ? trim((string) $value) : null;
    }

    private function parseXml(string $body): ?SimpleXMLElement
    {
        $previous = libxml_use_internal_errors(true);

        try {
            $xml = simplexml_load_string($body, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOBLANKS);

            return $xml instanceof SimpleXMLElement ? $xml : null;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    private function taxpayerId(NavTechnicalUserCredentials $credentials): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $credentials->secret('tax_number'));

        return is_string($digits) && strlen($digits) >= 8 ? substr($digits, 0, 8) : null;
    }

    private function isDate(string $date): bool
    {
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);

        return $parsed !== false && $parsed->format('Y-m-d') === $date;
    }

    private function validSoftwareName(string $name): bool
    {
        return preg_match('/\A(?=.{1,100}\z)[A-ZÁÉÍÓÖŐÚÜŰa-záéíóöőúüű0-9.\s\-@+_]+\z/u', $name) === 1;
    }
}
