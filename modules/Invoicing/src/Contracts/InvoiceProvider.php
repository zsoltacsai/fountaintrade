<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts;

interface InvoiceProvider
{
    public function code(): string;

    /**
     * @return array<string, list<mixed>>
     */
    public function configurationRules(): array;

    public function isAsync(): bool;

    public function issue(
        InvoiceData $invoice,
        InvoiceProviderCredentials $credentials,
        string $operationKey,
    ): InvoiceProviderResult;

    public function enqueue(InvoiceData $invoice, InvoiceOperation $operation, string $operationKey): void;

    public function supportsOperation(InvoiceOperation $operation): bool;

    public function requestModification(
        InvoiceData $invoice,
        InvoiceData $original,
        InvoiceProviderCredentials $credentials,
        string $operationKey,
    ): InvoiceProviderResult;

    public function requestStorno(
        InvoiceData $invoice,
        InvoiceData $original,
        InvoiceProviderCredentials $credentials,
        string $operationKey,
    ): InvoiceProviderResult;

    public function reconcile(
        InvoiceData $invoice,
        InvoiceProviderCredentials $credentials,
        string $operationKey,
    ): InvoiceProviderResult;

    public function testConnection(InvoiceProviderCredentials $credentials): bool;

    public function fetchPdf(string $providerInvoiceId, InvoiceProviderCredentials $credentials): ?string;
}
