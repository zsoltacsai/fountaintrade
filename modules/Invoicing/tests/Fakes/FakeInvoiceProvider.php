<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\Fakes;

use FountainTrade\Invoicing\Contracts\InvoiceData;
use FountainTrade\Invoicing\Contracts\InvoiceOperation;
use FountainTrade\Invoicing\Contracts\InvoiceProvider;
use FountainTrade\Invoicing\Contracts\InvoiceProviderCredentials;
use FountainTrade\Invoicing\Contracts\InvoiceProviderResult;
use FountainTrade\Invoicing\Contracts\InvoiceStatus;

final class FakeInvoiceProvider implements InvoiceProvider
{
    public static ?string $pdfContents = null;

    public function code(): string
    {
        return 'fake';
    }

    public function configurationRules(): array
    {
        return [
            'api_key' => ['required', 'string', 'min:12', 'max:128'],
        ];
    }

    public function isAsync(): bool
    {
        return false;
    }

    public function issue(
        InvoiceData $invoice,
        InvoiceProviderCredentials $credentials,
        string $operationKey,
    ): InvoiceProviderResult {
        return new InvoiceProviderResult(InvoiceStatus::Uncertain, null, null);
    }

    public function enqueue(InvoiceData $invoice, InvoiceOperation $operation, string $operationKey): void {}

    public function supportsOperation(InvoiceOperation $operation): bool
    {
        return true;
    }

    public function requestModification(
        InvoiceData $invoice,
        InvoiceData $original,
        InvoiceProviderCredentials $credentials,
        string $operationKey,
    ): InvoiceProviderResult {
        return new InvoiceProviderResult(InvoiceStatus::Uncertain, null, null);
    }

    public function requestStorno(
        InvoiceData $invoice,
        InvoiceData $original,
        InvoiceProviderCredentials $credentials,
        string $operationKey,
    ): InvoiceProviderResult {
        return new InvoiceProviderResult(InvoiceStatus::Uncertain, null, null);
    }

    public function reconcile(
        InvoiceData $invoice,
        InvoiceProviderCredentials $credentials,
        string $operationKey,
    ): InvoiceProviderResult {
        return new InvoiceProviderResult(InvoiceStatus::Uncertain, null, null);
    }

    public function testConnection(InvoiceProviderCredentials $credentials): bool
    {
        return true;
    }

    public function fetchPdf(string $providerInvoiceId, InvoiceProviderCredentials $credentials): ?string
    {
        return self::$pdfContents;
    }
}
