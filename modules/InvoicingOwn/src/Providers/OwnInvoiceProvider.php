<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Providers;

use Carbon\CarbonImmutable;
use FountainTrade\Invoicing\Contracts\Country\InvoiceCountryProfileRegistry;
use FountainTrade\Invoicing\Contracts\InvalidInvoice;
use FountainTrade\Invoicing\Contracts\InvoiceData;
use FountainTrade\Invoicing\Contracts\InvoiceOperation;
use FountainTrade\Invoicing\Contracts\InvoicePdfStore;
use FountainTrade\Invoicing\Contracts\InvoiceProvider;
use FountainTrade\Invoicing\Contracts\InvoiceProviderAvailability;
use FountainTrade\Invoicing\Contracts\InvoiceProviderCredentials;
use FountainTrade\Invoicing\Contracts\InvoiceProviderDerivedReconciliation;
use FountainTrade\Invoicing\Contracts\InvoiceProviderPreflight;
use FountainTrade\Invoicing\Contracts\InvoiceProviderRejected;
use FountainTrade\Invoicing\Contracts\InvoiceProviderResult;
use FountainTrade\Invoicing\Contracts\InvoiceStatus;
use FountainTrade\Invoicing\Contracts\InvoiceType;
use FountainTrade\InvoicingOwn\Activation\OwnInvoicerActivation;
use FountainTrade\InvoicingOwn\Deadlines\IssuanceBlock;
use FountainTrade\InvoicingOwn\Documents\IssueOwnDocument;
use FountainTrade\InvoicingOwn\Documents\OwnIssueRefused;
use FountainTrade\InvoicingOwn\Models\OwnDocument;
use FountainTrade\InvoicingOwn\Models\OwnDocumentFile;
use FountainTrade\InvoicingOwn\Numbering\OwnSeriesManager;
use FountainTrade\InvoicingOwn\Pdf\OwnDocumentPdf;
use FountainTrade\InvoicingOwn\Quota\OwnInvoiceQuotaExceeded;
use RuntimeException;

final readonly class OwnInvoiceProvider implements InvoiceProvider, InvoiceProviderAvailability, InvoiceProviderDerivedReconciliation, InvoiceProviderPreflight
{
    public const string CODE = 'own';

    public function __construct(
        private OwnInvoicerActivation $activation,
        private OwnSeriesManager $series,
        private IssueOwnDocument $issuer,
        private OwnDocumentPdf $pdf,
        private InvoicePdfStore $store,
        private InvoiceCountryProfileRegistry $profiles,
        private OwnIssuanceGate $gate,
        private IssuanceBlock $block,
    ) {}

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
        return config('invoicing-own.pdf_download_hardened') === true
            && $this->activation->flagActive()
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
        if ($operation !== InvoiceOperation::Issue) {
            return $original !== null && $this->derivedReady($invoice, $this->typeOf($operation), $original);
        }

        if ($this->block->active()) {
            throw InvalidInvoice::issuanceBlocked();
        }

        return $this->issuanceReady()
            && $invoice->seller?->countryCode === $this->activation->settings()?->profile_country_code;
    }

    public function issue(InvoiceData $invoice, InvoiceProviderCredentials $credentials, string $operationKey): InvoiceProviderResult
    {
        if ($invoice->providerCode !== self::CODE || $invoice->type !== InvoiceType::Normal || $invoice->status !== InvoiceStatus::Uncertain) {
            throw InvoiceProviderRejected::because('invalid_invoice_state');
        }

        $existing = OwnDocument::query()->where('tenant_id', $invoice->tenantId)->where('operation_key', $operationKey)->first();

        if ($existing === null) {
            $this->assertEntitled($invoice);
        }

        if ($existing === null && ! $this->issuanceReady()) {
            throw InvoiceProviderRejected::because('own_issuance_not_ready');
        }

        if ($existing === null && $this->block->active()) {
            throw InvoiceProviderRejected::because('issuance_blocked');
        }

        return $this->issueAndRender($invoice, $operationKey, null);
    }

    public function enqueue(InvoiceData $invoice, InvoiceOperation $operation, string $operationKey): void
    {
        throw $this->notImplemented();
    }

    public function supportsOperation(InvoiceOperation $operation): bool
    {
        return $this->issuanceReady();
    }

    public function requestModification(
        InvoiceData $invoice,
        InvoiceData $original,
        InvoiceProviderCredentials $credentials,
        string $operationKey,
    ): InvoiceProviderResult {
        return $this->issueDerived($invoice, $original, InvoiceType::Modification, $operationKey);
    }

    public function requestStorno(
        InvoiceData $invoice,
        InvoiceData $original,
        InvoiceProviderCredentials $credentials,
        string $operationKey,
    ): InvoiceProviderResult {
        return $this->issueDerived($invoice, $original, InvoiceType::Storno, $operationKey);
    }

    public function reconcileDerived(
        InvoiceData $invoice,
        InvoiceData $original,
        InvoiceProviderCredentials $credentials,
        string $operationKey,
    ): InvoiceProviderResult {
        return $this->reconcile($invoice, $credentials, $operationKey);
    }

    public function reconcile(InvoiceData $invoice, InvoiceProviderCredentials $credentials, string $operationKey): InvoiceProviderResult
    {
        $document = OwnDocument::query()->where('operation_key', $operationKey)->where('invoice_id', $invoice->id)->first();

        if ($document === null) {
            throw InvoiceProviderRejected::because('document_not_found');
        }

        $this->pdf->attempt($document);

        return $this->result($document);
    }

    public function testConnection(InvoiceProviderCredentials $credentials): bool
    {
        return $this->isAvailableForCurrentTenant()
            && $this->activation->sellerProfile()?->readiness($this->tenantId()) === [];
    }

    public function fetchPdf(string $providerInvoiceId, InvoiceProviderCredentials $credentials): ?string
    {
        if (preg_match('/^[1-9][0-9]{0,18}$/', $providerInvoiceId) !== 1) {
            return null;
        }

        $document = OwnDocument::query()->whereKey((int) $providerInvoiceId)->first();
        $file = $document === null ? null : OwnDocumentFile::query()->where('document_id', $document->id)->first();

        if ($document === null) {
            return null;
        }

        if ($file === null) {
            return null;
        }

        $bytes = $this->store->contents($document->invoice_id);

        if ($bytes === null) {
            return null;
        }

        if (! hash_equals($file->sha256, hash('sha256', $bytes))) {
            throw new RuntimeException('The stored own invoice PDF does not match its recorded digest.');
        }

        return $bytes;
    }

    private function issueDerived(InvoiceData $invoice, InvoiceData $original, InvoiceType $type, string $operationKey): InvoiceProviderResult
    {
        if (
            $invoice->providerCode !== self::CODE
            || $original->providerCode !== self::CODE
            || $invoice->type !== $type
            || $invoice->status !== InvoiceStatus::Uncertain
            || $invoice->originalInvoiceId !== $original->id
            || $original->status !== InvoiceStatus::Issued
        ) {
            throw InvoiceProviderRejected::because('invalid_invoice_state');
        }

        $existing = OwnDocument::query()->where('tenant_id', $invoice->tenantId)->where('operation_key', $operationKey)->first();

        if ($existing === null) {
            $this->assertEntitled($invoice);
        }

        if ($existing === null && ! $this->derivedReady($invoice, $type, $original)) {
            throw InvoiceProviderRejected::because('own_issuance_not_ready');
        }

        return $this->issueAndRender($invoice, $operationKey, $original);
    }

    private function assertEntitled(InvoiceData $invoice): void
    {
        $profileCountry = $this->activation->settings()?->profile_country_code;

        if ($invoice->seller === null || ($profileCountry !== null && $invoice->seller->countryCode !== $profileCountry)) {
            throw InvoiceProviderRejected::because('invalid_invoice_state');
        }

        if (! $this->gate->packageEntitled($invoice->seller->countryCode)) {
            throw InvoiceProviderRejected::because('package_not_entitled');
        }

        if (! $this->gate->actorMayIssue($invoice->actorId)) {
            throw InvoiceProviderRejected::because('not_authorized');
        }
    }

    private function issueAndRender(InvoiceData $invoice, string $operationKey, ?InvoiceData $original): InvoiceProviderResult
    {
        try {
            $document = $this->issuer->issue($invoice, $operationKey, $original);
        } catch (OwnIssueRefused $refused) {
            throw InvoiceProviderRejected::because($refused->reason, null, $refused->details);
        } catch (OwnInvoiceQuotaExceeded) {
            throw InvoiceProviderRejected::because('quota_exceeded');
        }

        $this->pdf->attempt($document);

        return $this->result($document);
    }

    private function derivedReady(InvoiceData $invoice, InvoiceType $type, InvoiceData $original): bool
    {
        if ($type === InvoiceType::Normal || $invoice->type !== $type || $invoice->originalInvoiceId !== $original->id) {
            return false;
        }

        $document = OwnDocument::query()->where('invoice_id', $original->id)->first();

        if ($document === null || $invoice->seller?->countryCode !== $document->profile_country_code) {
            return false;
        }

        $profile = $this->profiles->find($document->profile_country_code);

        return $profile !== null
            && $this->issuanceReady()
            && $profile->readiness($this->tenantId()) === [];
    }

    private function typeOf(InvoiceOperation $operation): InvoiceType
    {
        return match ($operation) {
            InvoiceOperation::Issue => InvoiceType::Normal,
            InvoiceOperation::Modification => InvoiceType::Modification,
            InvoiceOperation::Storno => InvoiceType::Storno,
        };
    }

    private function issuanceReady(): bool
    {
        return config('invoicing-own.issuance_enabled') === true
            && $this->isAvailableForCurrentTenant()
            && $this->series->numberingConfirmed()
            && $this->series->open() !== null
            && $this->activation->sellerProfile()?->readiness($this->tenantId()) === [];
    }

    private function result(OwnDocument $document): InvoiceProviderResult
    {
        return new InvoiceProviderResult(
            InvoiceStatus::Issued,
            (string) $document->id,
            $document->document_number,
            null,
            CarbonImmutable::parse($document->issued_at),
            CarbonImmutable::parse($document->invoice_date),
        );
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
