<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingSzamlazz\Providers;

use FountainTrade\Invoicing\Contracts\InvoiceData;
use FountainTrade\Invoicing\Contracts\InvoiceOperation;
use FountainTrade\Invoicing\Contracts\InvoiceProvider;
use FountainTrade\Invoicing\Contracts\InvoiceProviderCredentials;
use FountainTrade\Invoicing\Contracts\InvoiceProviderResult;
use FountainTrade\Invoicing\Contracts\InvoiceStatus;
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
        $this->mapper->assertIssueable($invoice);
        throw new UnsupportedInvoiceData('required_contract_fields');
    }

    public function enqueue(InvoiceData $invoice, InvoiceOperation $operation, string $operationKey): void
    {
        throw new RuntimeException('Számlázz.hu adapter is synchronous.');
    }

    public function supportsOperation(InvoiceOperation $operation): bool
    {
        return true;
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

        if ($number === null || $number === '') {
            return new InvoiceProviderResult(InvoiceStatus::Uncertain, null, null, 'missing_provider_reference');
        }

        $response = $this->client->send('action-szamla_agent_xml', $this->mapper->mapReconcile($number), $this->agentKey($credentials));
        $this->client->assertSuccessful($response);

        return new InvoiceProviderResult(InvoiceStatus::Issued, $number, $number);
    }

    public function testConnection(InvoiceProviderCredentials $credentials): bool
    {
        return $credentials->providerCode === $this->code() && $credentials->secret('agent_key') !== null;
    }

    public function fetchPdf(string $providerInvoiceId, InvoiceProviderCredentials $credentials): ?string
    {
        $response = $this->client->send('action-szamla_agent_pdf', $this->mapper->mapPdfQuery($providerInvoiceId), $this->agentKey($credentials));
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
