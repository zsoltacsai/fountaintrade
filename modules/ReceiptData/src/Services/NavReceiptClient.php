<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Services;

use FountainTrade\Invoicing\Contracts\NavTechnicalUserCredentials;
use FountainTrade\ReceiptData\Contracts\NavEnvironment;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use SimpleXMLElement;
use XMLWriter;

final readonly class NavReceiptClient
{
    private const int TIMEOUT_SECONDS = 15;

    private const int LIST_PAGE_SIZE = 100;

    private const int LIST_MAX_PAGES = 5;

    public function __construct(private NavReceiptAuthToken $authToken) {}

    public function create(
        NavTechnicalUserCredentials $credentials,
        ReceiptDataReport $report,
        string $softwareName,
        string $requestId,
        NavEnvironment $environment = NavEnvironment::Sandbox,
    ): NavReceiptOutcome {
        $url = NavReceiptEndpoint::url('receipt/create', $environment);
        $taxpayerId = NavTaxpayerId::fromCredentials($credentials);
        $token = $taxpayerId === null ? null : $this->authToken->authenticate($credentials, $environment);

        if ($taxpayerId === null || $token === null) {
            return NavReceiptOutcome::transient('authentication_failed');
        }

        $body = $this->createXml($report, $taxpayerId, $softwareName, $requestId);

        try {
            $response = Http::accept('application/xml')
                ->withoutRedirecting()
                ->withHeaders(['Authorization' => $token->authorizationHeader()])
                ->withBody($body, 'application/xml')
                ->timeout(self::TIMEOUT_SECONDS)
                ->post($url);
        } catch (ConnectionException) {
            return NavReceiptOutcome::unknown('connection');
        } catch (HttpClientException) {
            return NavReceiptOutcome::unknown('request_failed');
        }

        return $this->classifyCreate($response);
    }

    public function findExisting(
        NavTechnicalUserCredentials $credentials,
        ReceiptDataReport $report,
        NavEnvironment $environment = NavEnvironment::Sandbox,
    ): NavReceiptOutcome {
        $url = NavReceiptEndpoint::url('receipt/list', $environment);
        $taxpayerId = NavTaxpayerId::fromCredentials($credentials);
        $token = $taxpayerId === null ? null : $this->authToken->authenticate($credentials, $environment);

        if ($taxpayerId === null || $token === null) {
            return NavReceiptOutcome::transient('authentication_failed');
        }

        $conflict = false;
        $complete = false;

        for ($page = 1; $page <= self::LIST_MAX_PAGES; $page++) {
            $body = $this->listXml($report, $taxpayerId, $page);

            try {
                $response = Http::accept('application/xml')
                    ->withoutRedirecting()
                    ->withHeaders(['Authorization' => $token->authorizationHeader()])
                    ->withBody($body, 'application/xml')
                    ->timeout(self::TIMEOUT_SECONDS)
                    ->post($url);
            } catch (HttpClientException) {
                return NavReceiptOutcome::transient('list_unavailable');
            }

            $xml = $response->successful() ? $this->parseXml($response->body()) : null;

            if (! $xml instanceof SimpleXMLElement || $this->value($xml, 'resultCode') !== 'SUCCESS') {
                return NavReceiptOutcome::transient('list_unavailable');
            }

            foreach ($this->nodes($xml, 'receipt') as $receipt) {
                $match = $this->compare($receipt, $report);

                if ($match?->kind === NavOutcomeKind::Found) {
                    return $match;
                }

                $conflict = $conflict || $match !== null;
            }

            $total = (int) ($this->value($xml, 'totalRowCount') ?? 0);

            if ($total <= $page * self::LIST_PAGE_SIZE) {
                $complete = true;

                break;
            }
        }

        if (! $complete) {
            return NavReceiptOutcome::transient('list_incomplete');
        }

        return $conflict ? NavReceiptOutcome::conflict() : NavReceiptOutcome::notFound();
    }

    private function compare(SimpleXMLElement $receipt, ReceiptDataReport $report): ?NavReceiptOutcome
    {
        $date = $this->value($receipt, 'applicableDate');
        $serial = $this->value($receipt, 'serialNumber');
        $status = $this->value($receipt, 'status');
        $id = $this->value($receipt, 'id');

        if ($status !== 'RECORDED' || $date !== $report->applicableDate->toDateString() || $serial !== $report->serialNumber || $id === null) {
            return null;
        }

        $sameData = (int) $this->value($receipt, 'numberOfSaleDocument') === $report->saleDocumentCount
            && (int) $this->value($receipt, 'numberOfModifyingDocument') === $report->modifyingDocumentCount
            && $this->wholeAmount($this->value($receipt, 'totalAmount')) === $report->totalMinor;

        return $sameData && $this->validReceiptId($id) ? NavReceiptOutcome::found($id) : NavReceiptOutcome::conflict();
    }

    private function classifyCreate(Response $response): NavReceiptOutcome
    {
        $status = $response->status();
        $xml = $this->parseXml($response->body());
        $errorCode = $xml instanceof SimpleXMLElement ? $this->safeCode($this->value($xml, 'errorCode')) : null;
        $resultCode = $xml instanceof SimpleXMLElement ? $this->value($xml, 'resultCode') : null;

        if ($errorCode !== null) {
            return match ($errorCode) {
                'EPGP9000' => NavReceiptOutcome::transient($errorCode),
                'EPGP0010' => NavReceiptOutcome::unknown($errorCode),
                default => $status >= 500 ? NavReceiptOutcome::unknown($errorCode) : NavReceiptOutcome::rejected($errorCode),
            };
        }

        if ($status === 429) {
            return NavReceiptOutcome::transient('rate_limited');
        }

        if ($status === 401 || $status === 403) {
            return NavReceiptOutcome::transient('authentication_failed');
        }

        if ($status >= 500) {
            return NavReceiptOutcome::unknown('http_'.$status);
        }

        if ($status >= 400) {
            return NavReceiptOutcome::rejected('http_'.$status);
        }

        $id = $xml instanceof SimpleXMLElement ? $this->value($xml, 'id') : null;

        if ($resultCode === 'SUCCESS' && $id !== null && $this->validReceiptId($id)) {
            return NavReceiptOutcome::accepted($id);
        }

        return NavReceiptOutcome::unknown('invalid_response');
    }

    private function createXml(ReceiptDataReport $report, string $taxpayerId, string $softwareName, string $requestId): string
    {
        $writer = $this->startRequest('CreateReceiptRequest', $requestId);
        $writer->writeElement('taxPayerId', $taxpayerId);
        $writer->startElement('issuingSoftware');
        $writer->writeElement('name', $softwareName);
        $writer->endElement();
        $writer->writeElement('applicableDate', $report->applicableDate->toDateString());
        $writer->writeElement('serialNumber', $report->serialNumber);
        $writer->writeElement('currency', $report->currencyCode);
        $writer->writeElement('exchangeRate', '1');
        $writer->startElement('vatCategoryItems');

        foreach ($report->categories as $category) {
            $writer->startElement('vatCategory');
            $writer->writeElement('vat', $category['vat']);
            $writer->writeElement('saleDocument', $this->amount($category['sale_minor']));
            $writer->writeElement('modifyingDocument', $this->amount($category['modifying_minor']));
            $writer->endElement();
        }

        $writer->endElement();
        $writer->writeElement('total', $this->amount($report->totalMinor));
        $writer->writeElement('numberOfSaleDocument', (string) $report->saleDocumentCount);
        $writer->writeElement('numberOfModifyingDocument', (string) $report->modifyingDocumentCount);

        return $this->finish($writer);
    }

    private function listXml(ReceiptDataReport $report, string $taxpayerId, int $page): string
    {
        $writer = $this->startRequest('ReceiptListRequest', (string) Str::uuid(), ['xmlns:page' => 'http://schemas.nav.gov.hu/NTCA/2.0/common/paging']);
        $writer->startElement('paging');
        $writer->writeElement('page:pageSize', (string) self::LIST_PAGE_SIZE);
        $writer->writeElement('page:page', (string) $page);
        $writer->endElement();
        $writer->startElement('ordering');
        $writer->writeElement('property', 'APPLICABLE_DATE');
        $writer->writeElement('direction', 'DESC');
        $writer->endElement();
        $writer->writeElement('taxPayerId', $taxpayerId);
        $writer->writeElement('from', $report->applicableDate->toDateString());
        $writer->writeElement('to', $report->applicableDate->toDateString());

        return $this->finish($writer);
    }

    /**
     * @param  array<string, string>  $namespaces
     */
    private function startRequest(string $root, string $requestId, array $namespaces = []): XMLWriter
    {
        $writer = new XMLWriter;
        $writer->openMemory();
        $writer->startDocument('1.0', 'UTF-8');
        $writer->startElement($root);
        $writer->writeAttribute('xmlns', 'http://schemas.nav.gov.hu/NTCA/1.0/receipt');
        $writer->writeAttribute('xmlns:srv', 'http://schemas.nav.gov.hu/NTCA/2.0/common/service');

        foreach ($namespaces as $prefix => $uri) {
            $writer->writeAttribute($prefix, $uri);
        }

        $writer->startElement('srv:context');
        $writer->writeElement('srv:requestId', $requestId);
        $writer->writeElement('srv:timestamp', now('UTC')->format('Y-m-d\TH:i:s.v\Z'));
        $writer->endElement();

        return $writer;
    }

    private function finish(XMLWriter $writer): string
    {
        $writer->endElement();
        $writer->endDocument();

        return $writer->outputMemory();
    }

    private function amount(int $minor): string
    {
        return sprintf('%d.00', $minor);
    }

    private function wholeAmount(?string $amount): ?int
    {
        if ($amount === null || preg_match('/\A(-?[0-9]{1,15})(?:\.0{1,2})?\z/', $amount, $matches) !== 1) {
            return null;
        }

        return (int) $matches[1];
    }

    private function validReceiptId(string $id): bool
    {
        return preg_match('/\A[0-9]{8}_[0-9]{8}_[0-9]+\z/', $id) === 1 && strlen($id) <= 50;
    }

    private function safeCode(?string $code): ?string
    {
        if ($code === null) {
            return null;
        }

        return preg_match('/\A[A-Za-z0-9_]{1,32}\z/', $code) === 1 ? $code : 'unknown';
    }

    /**
     * @return list<SimpleXMLElement>
     */
    private function nodes(SimpleXMLElement $xml, string $name): array
    {
        return array_values($xml->xpath('//*[local-name()="'.$name.'"]') ?: []);
    }

    private function value(SimpleXMLElement $xml, string $name): ?string
    {
        $node = ($xml->xpath('.//*[local-name()="'.$name.'"]') ?: [])[0] ?? null;

        return $node instanceof SimpleXMLElement && trim((string) $node) !== '' ? trim((string) $node) : null;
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
}
