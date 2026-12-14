<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Providers;

use FountainTrade\Invoicing\Contracts\InvoiceData;
use FountainTrade\Invoicing\Contracts\InvoiceOperation;
use FountainTrade\Invoicing\Contracts\InvoiceProvider;
use FountainTrade\Invoicing\Contracts\InvoiceProviderAvailability;
use FountainTrade\Invoicing\Contracts\InvoiceProviderCredentials;
use FountainTrade\Invoicing\Contracts\InvoiceProviderPreflight;
use FountainTrade\Invoicing\Contracts\InvoiceProviderRejected;
use FountainTrade\Invoicing\Contracts\InvoiceProviderResult;
use FountainTrade\InvoicingOwn\Activation\OwnInvoicerActivation;

final readonly class OwnInvoiceProvider implements InvoiceProvider, InvoiceProviderAvailability, InvoiceProviderPreflight
{
    public const string CODE = 'own';

    public function __construct(private OwnInvoicerActivation $activation) {}

    public function code(): string
    {
        return self::CODE;
    }

    public function configurationRules(): array
    {
        return [];
    }

    public function isAsync(): bool
    {
        return false;
    }

    public function isAvailableForCurrentTenant(): bool
    {
        return $this->activation->flagActive()
            && $this->activation->isActive()
            && $this->activation->declarationsApproved($this->activation->settings()?->declarations_version)
            && $this->activation->sellerProfile() !== null;
    }

    public function isLocallyReady(
        InvoiceData $invoice,
        InvoiceOperation $operation,
        ?InvoiceData $original,
        InvoiceProviderCredentials $credentials,
    ): bool {
        return $this->issuanceReady()
            && $invoice->seller?->countryCode === $this->activation->settings()?->profile_country_code;
    }

    public function issue(InvoiceData $invoice, InvoiceProviderCredentials $credentials, string $operationKey): InvoiceProviderResult
    {
        throw $this->notImplemented();
    }

    public function enqueue(InvoiceData $invoice, InvoiceOperation $operation, string $operationKey): void
    {
        throw $this->notImplemented();
    }

    public function supportsOperation(InvoiceOperation $operation): bool
    {
        return false;
    }

    public function requestModification(
        InvoiceData $invoice,
        InvoiceData $original,
        InvoiceProviderCredentials $credentials,
        string $operationKey,
    ): InvoiceProviderResult {
        throw $this->notImplemented();
    }

    public function requestStorno(
        InvoiceData $invoice,
        InvoiceData $original,
        InvoiceProviderCredentials $credentials,
        string $operationKey,
    ): InvoiceProviderResult {
        throw $this->notImplemented();
    }

    public function reconcile(InvoiceData $invoice, InvoiceProviderCredentials $credentials, string $operationKey): InvoiceProviderResult
    {
        throw $this->notImplemented();
    }

    public function testConnection(InvoiceProviderCredentials $credentials): bool
    {
        return $this->isAvailableForCurrentTenant()
            && $this->activation->sellerProfile()?->readiness($this->tenantId()) === [];
    }

    public function fetchPdf(string $providerInvoiceId, InvoiceProviderCredentials $credentials): ?string
    {
        return null;
    }

    private function issuanceReady(): bool
    {
        return config('invoicing-own.issuance_enabled') === true
            && $this->isAvailableForCurrentTenant()
            && $this->activation->sellerProfile()?->readiness($this->tenantId()) === [];
    }

    private function tenantId(): int
    {
        return $this->activation->tenantId();
    }

    private function notImplemented(): InvoiceProviderRejected
    {
        return InvoiceProviderRejected::because('own_issuance_not_implemented');
    }
}
