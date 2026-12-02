<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingSzamlazz\Providers;

use FountainTrade\Invoicing\Contracts\InvoiceData;
use FountainTrade\Invoicing\Contracts\InvoiceOperation;
use FountainTrade\Invoicing\Contracts\InvoiceProvider;
use FountainTrade\Invoicing\Contracts\InvoiceProviderCredentials;
use FountainTrade\Invoicing\Contracts\InvoiceProviderResult;
use FountainTrade\Invoicing\Contracts\InvoiceStatus;
use FountainTrade\Invoicing\Contracts\InvoiceType;
use FountainTrade\InvoicingSzamlazz\Exceptions\UnsupportedInvoiceData;
use FountainTrade\InvoicingSzamlazz\Services\AgentClient;
use FountainTrade\InvoicingSzamlazz\Services\AgentXmlMapper;
use RuntimeException;

final readonly class SzamlazzInvoiceProvider implements InvoiceProvider
{
    public function __construct(private AgentClient $client, private AgentXmlMapper $mapper) {}

    public function code(): string
    {
        return 'szamlazz';
    }

    public function configurationRules(): array
    {
        return ['agent_key' => ['required', 'string', 'min:1', 'max:512']];
    }

    public function isAsync(): bool
    {
        return false;
    }

    public function issue(InvoiceData $invoice, InvoiceProviderCredentials $credentials, string $operationKey): InvoiceProviderResult
    {
        if ($invoice->type !== InvoiceType::Normal || $invoice->status !== InvoiceStatus::Uncertain) {
            throw new UnsupportedInvoiceData('invoice_operation');
        }

        if (preg_match('/^[A-Za-z0-9._:-]{16,128}$/D', $operationKey) !== 1) {
            throw new UnsupportedInvoiceData('operation_key');
        }

        $agentKey = $this->agentKey($credentials);
        $xml = $this->mapper->mapIssue($invoice, $operationKey, $agentKey);
        $response = $this->client->send('action-szamla_agent_xml', $xml);
        $this->client->assertSuccessful($response);
        $result = simplexml_load_string($response->body(), options: LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

        if ($result === false) {
            return new InvoiceProviderResult(InvoiceStatus::Uncertain, null, null, 'unrecognized_response');
        }

        $successful = strtolower(trim((string) ($result->sikeres ?? '')));
        $invoiceNumber = trim((string) ($result->szamlaszam ?? ''));

        if ($successful !== 'true' || $invoiceNumber === '') {
            return new InvoiceProviderResult(InvoiceStatus::Uncertain, null, null, 'provider_not_confirmed');
        }

        return new InvoiceProviderResult(InvoiceStatus::Issued, $invoiceNumber, $invoiceNumber);
    }

    public function enqueue(InvoiceData $invoice, InvoiceOperation $operation, string $operationKey): void
    {
        throw new RuntimeException('Számlázz.hu adapter is synchronous.');
    }

    public function supportsOperation(InvoiceOperation $operation): bool
    {
        return false;
    }

    public function requestModification(InvoiceData $invoice, InvoiceData $original, InvoiceProviderCredentials $credentials, string $operationKey): InvoiceProviderResult
    {
        $this->mapper->assertIssueable($invoice);
        throw new UnsupportedInvoiceData('modification_reference_contract');
    }

    public function requestStorno(InvoiceData $invoice, InvoiceData $original, InvoiceProviderCredentials $credentials, string $operationKey): InvoiceProviderResult
    {
        $this->mapper->assertIssueable($invoice);
        throw new UnsupportedInvoiceData('storno_reference_contract');
    }

    public function reconcile(InvoiceData $invoice, InvoiceProviderCredentials $credentials, string $operationKey): InvoiceProviderResult
    {
        $number = $invoice->invoiceNumber ?? $invoice->providerInvoiceId;
        $response = $this->client->send('action-szamla_agent_xml', $this->mapper->mapReconcile($number, $operationKey, $this->agentKey($credentials)));
        $this->client->assertSuccessful($response);

        $xml = simplexml_load_string($response->body(), options: LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

        if ($xml === false) {
            return new InvoiceProviderResult(InvoiceStatus::Uncertain, null, null, 'unrecognized_response');
        }

        $successful = strtolower((string) ($xml->sikeres ?? ''));
        $providerNumber = (string) ($xml->szamlaszam ?? '');

        if ($successful !== 'true' || $providerNumber === '') {
            return new InvoiceProviderResult(InvoiceStatus::Uncertain, null, null, 'provider_not_confirmed');
        }

        return new InvoiceProviderResult(InvoiceStatus::Issued, $providerNumber, $providerNumber);
    }

    public function testConnection(InvoiceProviderCredentials $credentials): bool
    {
        if ($credentials->providerCode !== $this->code() || $credentials->secret('agent_key') === null) {
            return false;
        }

        try {
            return $this->client->checkConnection();
        } catch (RuntimeException) {
            return false;
        }
    }

    public function fetchPdf(string $providerInvoiceId, InvoiceProviderCredentials $credentials): ?string
    {
        $response = $this->client->send('action-szamla_agent_pdf', $this->mapper->mapPdfQuery($providerInvoiceId, $this->agentKey($credentials)));
        $this->client->assertSuccessful($response);
        $body = $response->body();

        return str_starts_with($body, '%PDF-') ? $body : null;
    }

    private function agentKey(InvoiceProviderCredentials $credentials): string
    {
        if ($credentials->providerCode !== $this->code() || ($key = $credentials->secret('agent_key')) === null || $key === '') {
            throw new RuntimeException('Számlázz.hu credentials are not configured.');
        }

        return $key;
    }
}
