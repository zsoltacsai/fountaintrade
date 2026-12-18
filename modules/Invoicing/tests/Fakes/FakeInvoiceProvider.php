<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\Fakes;

use FountainTrade\Invoicing\Contracts\InvalidInvoice;
use FountainTrade\Invoicing\Contracts\InvoiceData;
use FountainTrade\Invoicing\Contracts\InvoiceOperation;
use FountainTrade\Invoicing\Contracts\InvoiceProvider;
use FountainTrade\Invoicing\Contracts\InvoiceProviderCredentials;
use FountainTrade\Invoicing\Contracts\InvoiceProviderDerivedReconciliation;
use FountainTrade\Invoicing\Contracts\InvoiceProviderPreflight;
use FountainTrade\Invoicing\Contracts\InvoiceProviderResult;
use FountainTrade\Invoicing\Contracts\InvoiceStatus;

final class FakeInvoiceProvider implements InvoiceProvider, InvoiceProviderDerivedReconciliation, InvoiceProviderPreflight
{
    public static bool $ready = true;

    public static bool $issuanceBlocked = false;

    public static ?InvoiceData $preflightInvoice = null;

    public static ?InvoiceOperation $preflightOperation = null;

    public static ?string $pdfContents = null;

    public static ?InvoiceProviderResult $issueResult = null;

    public static int $issueCalls = 0;

    public static ?\Throwable $issueFailure = null;

    public static ?\Closure $whileIssuing = null;

    public static ?\Throwable $reconcileFailure = null;

    public static ?InvoiceProviderResult $reconcileResult = null;

    public static ?\Throwable $stornoFailure = null;

    public static ?InvoiceProviderResult $derivedResult = null;

    public static int $derivedCalls = 0;

    public static ?\Throwable $derivedFailure = null;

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
        self::$issueCalls++;

        if (self::$whileIssuing !== null) {
            (self::$whileIssuing)($invoice, $operationKey);
        }

        if (self::$issueFailure !== null) {
            throw self::$issueFailure;
        }

        return self::$issueResult ?? new InvoiceProviderResult(InvoiceStatus::Uncertain, null, null);
    }

    public function enqueue(InvoiceData $invoice, InvoiceOperation $operation, string $operationKey): void {}

    public function supportsOperation(InvoiceOperation $operation): bool
    {
        return true;
    }

    public function isLocallyReady(
        InvoiceData $invoice,
        InvoiceOperation $operation,
        ?InvoiceData $original,
        InvoiceProviderCredentials $credentials,
    ): bool {
        self::$preflightInvoice = $invoice;
        self::$preflightOperation = $operation;

        if (self::$issuanceBlocked && $operation === InvoiceOperation::Issue) {
            throw InvalidInvoice::issuanceBlocked();
        }

        return self::$ready;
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
        if (self::$stornoFailure !== null) {
            throw self::$stornoFailure;
        }

        return new InvoiceProviderResult(InvoiceStatus::Uncertain, null, null);
    }

    public function reconcile(
        InvoiceData $invoice,
        InvoiceProviderCredentials $credentials,
        string $operationKey,
    ): InvoiceProviderResult {
        if (self::$reconcileFailure !== null) {
            throw self::$reconcileFailure;
        }

        return self::$reconcileResult ?? new InvoiceProviderResult(InvoiceStatus::Uncertain, null, null);
    }

    public function reconcileDerived(
        InvoiceData $invoice,
        InvoiceData $original,
        InvoiceProviderCredentials $credentials,
        string $operationKey,
    ): InvoiceProviderResult {
        self::$derivedCalls++;

        if (self::$derivedFailure !== null) {
            throw self::$derivedFailure;
        }

        return self::$derivedResult ?? new InvoiceProviderResult(InvoiceStatus::Uncertain, null, null);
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
