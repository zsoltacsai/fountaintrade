<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts;

interface InvoiceProvider
{
    public function isAsync(): bool;

    public function issue(InvoiceData $invoice, string $operationKey): InvoiceProviderResult;

    public function enqueue(InvoiceData $invoice, InvoiceOperation $operation, string $operationKey): void;

    public function supportsOperation(InvoiceOperation $operation): bool;

    public function requestModification(
        InvoiceData $invoice,
        InvoiceData $original,
        string $operationKey,
    ): InvoiceProviderResult;

    public function requestStorno(
        InvoiceData $invoice,
        InvoiceData $original,
        string $operationKey,
    ): InvoiceProviderResult;

    public function testConnection(): bool;

    public function fetchPdf(string $providerInvoiceId): ?string;
}
