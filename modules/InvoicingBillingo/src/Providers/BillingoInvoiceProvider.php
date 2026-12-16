<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingBillingo\Providers;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Vat\VatRateResolver;
use FountainTrade\Core\Contracts\Vat\VatTreatment;
use FountainTrade\Invoicing\Contracts\InvoiceData;
use FountainTrade\Invoicing\Contracts\InvoiceOperation;
use FountainTrade\Invoicing\Contracts\InvoiceProvider;
use FountainTrade\Invoicing\Contracts\InvoiceProviderAvailability;
use FountainTrade\Invoicing\Contracts\InvoiceProviderCredentials;
use FountainTrade\Invoicing\Contracts\InvoiceProviderDerivedReconciliation;
use FountainTrade\Invoicing\Contracts\InvoiceProviderPreflight;
use FountainTrade\Invoicing\Contracts\InvoiceProviderRejected;
use FountainTrade\Invoicing\Contracts\InvoiceProviderResult;
use FountainTrade\Invoicing\Contracts\InvoiceStatus;
use FountainTrade\Invoicing\Contracts\InvoiceType;
use FountainTrade\InvoicingBillingo\Client\BillingoApiException;
use FountainTrade\InvoicingBillingo\Client\BillingoClient;
use FountainTrade\InvoicingBillingo\Services\BillingoDocumentMapper;
use FountainTrade\InvoicingBillingo\Services\BillingoDocumentVerifier;
use FountainTrade\InvoicingBillingo\Services\BillingoPartnerVerifier;
use FountainTrade\InvoicingBillingo\Services\BillingoSellerProfileVerifier;
use FountainTrade\InvoicingBillingo\Services\BillingoTenantMappingDirectory;
use LogicException;

final readonly class BillingoInvoiceProvider implements InvoiceProvider, InvoiceProviderAvailability, InvoiceProviderDerivedReconciliation, InvoiceProviderPreflight
{
    public const string FEATURE = 'invoicing-billingo.provider';

    private const int LIST_PAGE_SIZE = 100;

    private const int LIST_MAX_PAGES = 5;

    public function __construct(
        private BillingoClient $client,
        private BillingoDocumentMapper $mapper,
        private BillingoDocumentVerifier $verifier,
        private BillingoPartnerVerifier $partners,
        private BillingoTenantMappingDirectory $mappings,
        private BillingoSellerProfileVerifier $sellerVerifier,
        private VatRateResolver $vatRates,
        private FeatureFlags $features,
    ) {}

    public function code(): string
    {
        return 'billingo';
    }

    public function isAvailableForCurrentTenant(): bool
    {
        return $this->features->active(self::FEATURE);
    }

    public function configurationRules(): array
    {
        return ['api_key' => ['required', 'string', 'max:4096']];
    }

    public function isAsync(): bool
    {
        return false;
    }

    public function issue(InvoiceData $invoice, InvoiceProviderCredentials $credentials, string $operationKey): InvoiceProviderResult
    {
        try {
            return $this->createDocument($invoice, $credentials, $operationKey);
        } catch (UnsupportedInvoiceData $exception) {
            throw InvoiceProviderRejected::because('unsupported_invoice_data', null, $exception->missingFields);
        } catch (BillingoApiException $exception) {
            if ($this->isDefinitiveRejection($exception)) {
                throw InvoiceProviderRejected::because('provider_http_error', $exception->httpStatus);
            }

            throw $exception;
        }
    }

    private function createDocument(InvoiceData $invoice, InvoiceProviderCredentials $credentials, string $operationKey): InvoiceProviderResult
    {
        if (! config('invoicing-billingo.issuance_enabled', false)) {
            throw new UnsupportedInvoiceData(['issuance_disabled']);
        }

        if (
            $invoice->status !== InvoiceStatus::Uncertain
            || $invoice->type !== InvoiceType::Normal
            || $invoice->providerCode !== $this->code()
            || $invoice->seller === null
            || $invoice->invoiceDate === null
            || $invoice->invoiceDate->toDateString() !== CarbonImmutable::now('Europe/Budapest')->toDateString()
        ) {
            throw new UnsupportedInvoiceData(['invoice_date_or_state']);
        }

        $settings = $this->mappings->settings();

        if ($settings === null || ! $this->sellerVerifier->matches(
            $invoice->seller,
            $credentials,
            (string) $settings->invoice_block_id,
            (string) $settings->seller_bank_account_id,
            $settings->seller_verification_fingerprint,
        )) {
            throw new UnsupportedInvoiceData(['seller_profile_not_verified']);
        }

        try {
            $verification = $this->sellerVerifier->verify(
                $invoice->seller,
                $credentials,
                (string) $settings->invoice_block_id,
                (string) $settings->seller_bank_account_id,
            );
        } catch (BillingoApiException $exception) {
            throw $exception;
        } catch (\RuntimeException) {
            throw new UnsupportedInvoiceData(['seller_profile_not_verified']);
        }

        if (! hash_equals((string) $settings->seller_verification_fingerprint, $verification)) {
            throw new UnsupportedInvoiceData(['seller_profile_changed']);
        }

        if (preg_match('/^[A-Za-z0-9-]{4,32}$/D', $this->mappings->installationId()) !== 1) {
            throw new UnsupportedInvoiceData(['installation_id']);
        }

        $apiKey = $this->apiKey($credentials);
        $vendorId = $this->mappings->vendorIdForInvoice($invoice);
        $existing = $this->documentByVendorId($apiKey, $vendorId);

        if ($existing !== null) {
            return $this->documentResult($invoice, $existing, $vendorId);
        }

        $partnerId = $this->mappings->partnerIdFor($invoice);

        if ($partnerId !== null && $this->partners->mismatch($invoice, $partnerId, $apiKey) !== null) {
            throw InvoiceProviderRejected::because(BillingoPartnerVerifier::MISMATCH);
        }

        try {
            $response = $this->client->post($apiKey, 'documents', $this->mapper->map($invoice, $this->mappings->vendorReference($invoice)));
        } catch (BillingoApiException $exception) {
            if ($exception->reason !== BillingoApiException::DUPLICATE_VENDOR_ID) {
                throw $exception;
            }

            $existing = $this->documentByVendorId($apiKey, $vendorId);

            return $existing === null
                ? new InvoiceProviderResult(InvoiceStatus::Uncertain, null, null, 'duplicate_vendor_id_unresolved')
                : $this->documentResult($invoice, $existing, $vendorId);
        }

        $document = $response->json();

        if (! is_array($document)) {
            return new InvoiceProviderResult(InvoiceStatus::Uncertain, null, null, 'invalid_provider_response');
        }

        $id = $document['id'] ?? null;
        $number = $document['invoice_number'] ?? null;
        $invoiceDate = $this->parseInvoiceDate($document['invoice_date'] ?? null);
        $returnedVendorId = $document['vendor_id'] ?? $vendorId;

        if (
            ! is_int($id)
            || $id < 1
            || ! is_string($number)
            || trim($number) === ''
            || ($document['type'] ?? null) !== 'invoice'
            || ($document['cancelled'] ?? null) !== false
            || ! is_string($returnedVendorId)
            || ! hash_equals($vendorId, $returnedVendorId)
            || $invoiceDate === null
            || $invoiceDate->toDateString() !== $invoice->invoiceDate->toDateString()
        ) {
            return new InvoiceProviderResult(
                InvoiceStatus::Uncertain,
                is_int($id) && $id > 0 ? (string) $id : null,
                null,
                'provider_document_mismatch',
            );
        }

        $mismatch = $this->verifier->mismatch($invoice, $document);

        if ($mismatch !== null) {
            return new InvoiceProviderResult(InvoiceStatus::Uncertain, (string) $id, null, $mismatch);
        }

        return new InvoiceProviderResult(
            InvoiceStatus::Issued,
            (string) $id,
            trim($number),
            invoiceDate: $invoiceDate,
        );
    }

    public function enqueue(InvoiceData $invoice, InvoiceOperation $operation, string $operationKey): void
    {
        throw new LogicException('Billingo provider operations are synchronous.');
    }

    public function supportsOperation(InvoiceOperation $operation): bool
    {
        return in_array($operation, [InvoiceOperation::Issue, InvoiceOperation::Storno], true)
            && config('invoicing-billingo.issuance_enabled', false) === true;
    }

    public function isLocallyReady(
        InvoiceData $invoice,
        InvoiceOperation $operation,
        ?InvoiceData $original,
        InvoiceProviderCredentials $credentials,
    ): bool {
        if ($operation === InvoiceOperation::Storno) {
            return $this->isStornoLocallyReady($invoice, $original, $credentials);
        }

        if (
            $operation !== InvoiceOperation::Issue
            || $original !== null
            || $invoice->status !== InvoiceStatus::Draft
            || $invoice->type !== InvoiceType::Normal
            || ($invoice->providerCode !== null && $invoice->providerCode !== $this->code())
            || $credentials->providerCode !== $this->code()
            || $invoice->seller === null
            || $invoice->invoiceDate === null
            || $invoice->invoiceDate->toDateString() !== CarbonImmutable::now('Europe/Budapest')->toDateString()
        ) {
            return false;
        }

        try {
            if ($this->apiKey($credentials) === '') {
                return false;
            }

            foreach ($invoice->lines as $line) {
                if ($line->vatRateCode === null) {
                    return false;
                }

                $rate = $this->vatRates->find($invoice->seller->countryCode, $line->vatRateCode, $invoice->invoiceDate);

                if (
                    $rate === null
                    || $rate->rateBasisPoints !== $line->vatRateBasisPoints
                    || $rate->treatment === VatTreatment::Unclassified
                    || $rate->treatment !== $line->vatTreatment
                ) {
                    return false;
                }
            }

            $settings = $this->mappings->settings();

            if (
                $settings === null
                || ! $this->sellerVerifier->matches(
                    $invoice->seller,
                    $credentials,
                    (string) $settings->invoice_block_id,
                    (string) $settings->seller_bank_account_id,
                    $settings->seller_verification_fingerprint,
                )
            ) {
                return false;
            }

            $this->mapper->validateDraft($invoice);

            return true;
        } catch (UnsupportedInvoiceData|\RuntimeException) {
            return false;
        }
    }

    public function requestModification(InvoiceData $invoice, InvoiceData $original, InvoiceProviderCredentials $credentials, string $operationKey): InvoiceProviderResult
    {
        $this->assertCredentials($credentials);
        $this->assertOriginalProviderInvoice($invoice, $original);

        throw new UnsupportedInvoiceData(['partner_id', 'block_id', 'fulfillment_date', 'due_date', 'payment_method', 'language', 'line_unit']);
    }

    public function requestStorno(InvoiceData $invoice, InvoiceData $original, InvoiceProviderCredentials $credentials, string $operationKey): InvoiceProviderResult
    {
        try {
            return $this->cancelDocument($invoice, $original, $credentials);
        } catch (UnsupportedInvoiceData $exception) {
            throw InvoiceProviderRejected::because('unsupported_invoice_data', null, $exception->missingFields);
        } catch (BillingoApiException $exception) {
            if ($exception->reason === BillingoApiException::CANNOT_CANCEL_DOCUMENT) {
                return new InvoiceProviderResult(InvoiceStatus::Uncertain, null, null, 'cancellation_state_unknown');
            }

            if ($this->isDefinitiveRejection($exception)) {
                throw InvoiceProviderRejected::because('provider_http_error', $exception->httpStatus);
            }

            throw $exception;
        }
    }

    public function reconcileDerived(InvoiceData $invoice, InvoiceData $original, InvoiceProviderCredentials $credentials, string $operationKey): InvoiceProviderResult
    {
        if ($invoice->type !== InvoiceType::Storno || ! $this->hasProviderDocumentId($invoice, $original)) {
            return new InvoiceProviderResult(InvoiceStatus::Uncertain, null, null, 'derived_reconciliation_unsupported');
        }

        $apiKey = $this->apiKey($credentials);
        $originalDocument = $this->document($apiKey, (string) $original->providerInvoiceId);

        if ($originalDocument === null || ($originalDocument['id'] ?? null) !== (int) $original->providerInvoiceId || ! is_bool($originalDocument['cancelled'] ?? null)) {
            return new InvoiceProviderResult(InvoiceStatus::Uncertain, null, null, 'invalid_provider_response');
        }

        if ($originalDocument['cancelled'] === false) {
            throw InvoiceProviderRejected::because('original_not_cancelled');
        }

        $window = $this->parseInvoiceDate($originalDocument['invoice_date'] ?? null);

        if ($window === null) {
            return new InvoiceProviderResult(InvoiceStatus::Uncertain, null, null, 'invalid_invoice_date');
        }

        $originalId = (int) $original->providerInvoiceId;
        $candidates = [];
        $page = 1;

        do {
            $list = $this->client->get($apiKey, 'documents', [
                'type' => 'cancellation',
                'start_date' => $window->toDateString(),
                'end_date' => CarbonImmutable::today('Europe/Budapest')->addDay()->toDateString(),
                'per_page' => self::LIST_PAGE_SIZE,
                'page' => $page,
            ])->json();

            $items = is_array($list) ? ($list['data'] ?? null) : null;

            if (! is_array($items)) {
                return new InvoiceProviderResult(InvoiceStatus::Uncertain, null, null, 'invalid_provider_response');
            }

            foreach ($items as $item) {
                if (is_array($item) && $this->cancels($item, $originalId, $original->invoiceNumber)) {
                    $candidates[] = $item;
                }
            }

            $lastPage = $list['last_page'] ?? null;

            if (! is_int($lastPage) || $lastPage < 1) {
                return new InvoiceProviderResult(InvoiceStatus::Uncertain, null, null, 'cancellation_lookup_incomplete');
            }

            $page++;
        } while ($page <= $lastPage && $page <= self::LIST_MAX_PAGES);

        if ($page <= $lastPage) {
            return new InvoiceProviderResult(InvoiceStatus::Uncertain, null, null, 'cancellation_lookup_incomplete');
        }

        if (count($candidates) !== 1) {
            return new InvoiceProviderResult(InvoiceStatus::Uncertain, null, null, $candidates === [] ? 'cancellation_document_not_found' : 'cancellation_document_ambiguous');
        }

        return $this->cancellationResult($candidates[0]);
    }

    public function reconcile(InvoiceData $invoice, InvoiceProviderCredentials $credentials, string $operationKey): InvoiceProviderResult
    {
        if ($invoice->type !== InvoiceType::Normal) {
            return new InvoiceProviderResult(InvoiceStatus::Uncertain, null, null, 'derived_reconciliation_required');
        }

        $apiKey = $this->apiKey($credentials);
        $vendorId = $this->mappings->vendorIdForInvoice($invoice);
        $document = $this->documentByVendorId($apiKey, $vendorId);

        if ($document === null && $this->mappings->installationId() !== '') {
            $vendorId = $this->mappings->legacyVendorIdForInvoice($invoice);
            $document = $this->documentByVendorId($apiKey, $vendorId);
        }

        if ($document === null) {
            throw InvoiceProviderRejected::because('document_not_found', 404);
        }

        return $this->documentResult($invoice, $document, $vendorId);
    }

    /** @return array<array-key, mixed>|null */
    private function documentByVendorId(string $apiKey, string $vendorId): ?array
    {
        try {
            $response = $this->client->get($apiKey, 'documents/vendor/'.rawurlencode($vendorId));
        } catch (BillingoApiException $exception) {
            if ($exception->httpStatus === 404) {
                return null;
            }

            throw $exception;
        }

        $document = $response->json();

        return is_array($document) ? $document : [];
    }

    /** @param array<array-key, mixed> $document */
    private function documentResult(InvoiceData $invoice, array $document, string $expectedVendorId): InvoiceProviderResult
    {
        if ($document === []) {
            return new InvoiceProviderResult(InvoiceStatus::Uncertain, null, null, 'invalid_provider_response');
        }

        $id = $document['id'] ?? null;
        $number = $document['invoice_number'] ?? null;
        $type = $document['type'] ?? null;
        $cancelled = $document['cancelled'] ?? null;
        if (! is_int($id) || $id < 1 || ! is_string($number) || trim($number) === '' || ! in_array($type, ['invoice', 'modification', 'cancellation'], true) || $cancelled !== false) {
            return new InvoiceProviderResult(InvoiceStatus::Uncertain, is_int($id) && $id > 0 ? (string) $id : null, null, 'document_not_issued');
        }

        if ($type !== 'invoice') {
            return new InvoiceProviderResult(InvoiceStatus::Uncertain, (string) $id, null, 'document_type_mismatch');
        }

        $returnedVendorId = $document['vendor_id'] ?? null;

        if ($returnedVendorId !== null && (! is_string($returnedVendorId) || ! hash_equals($expectedVendorId, $returnedVendorId))) {
            return new InvoiceProviderResult(InvoiceStatus::Uncertain, (string) $id, null, 'operation_reference_mismatch');
        }

        $invoiceDate = $this->parseInvoiceDate($document['invoice_date'] ?? null);

        if ($invoiceDate === null) {
            return new InvoiceProviderResult(InvoiceStatus::Uncertain, (string) $id, null, 'invalid_invoice_date');
        }

        if ($invoice->invoiceDate === null || $invoiceDate->toDateString() !== $invoice->invoiceDate->toDateString()) {
            return new InvoiceProviderResult(InvoiceStatus::Uncertain, (string) $id, null, 'invoice_date_mismatch');
        }

        $currency = $document['currency'] ?? null;

        if ($currency !== null && (! is_string($currency) || strtoupper($currency) !== $invoice->currencyCode)) {
            return new InvoiceProviderResult(InvoiceStatus::Uncertain, (string) $id, null, 'currency_mismatch');
        }

        $partnerId = is_array($document['partner'] ?? null) ? ($document['partner']['id'] ?? null) : null;

        if ($partnerId !== null && (! is_int($partnerId) || $this->mappings->partnerIdFor($invoice) !== (string) $partnerId)) {
            return new InvoiceProviderResult(InvoiceStatus::Uncertain, (string) $id, null, 'partner_mismatch');
        }

        $mismatch = $this->verifier->mismatch($invoice, $document);

        if ($mismatch !== null) {
            return new InvoiceProviderResult(InvoiceStatus::Uncertain, (string) $id, null, $mismatch);
        }

        return new InvoiceProviderResult(InvoiceStatus::Issued, (string) $id, $number, invoiceDate: $invoiceDate);
    }

    public function testConnection(InvoiceProviderCredentials $credentials): bool
    {
        try {
            $response = $this->client->get($this->apiKey($credentials), 'documents', ['per_page' => 1]);
            $payload = $response->json();

            return is_array($payload) && isset($payload['data']) && is_array($payload['data']);
        } catch (BillingoApiException) {
            return false;
        }
    }

    public function fetchPdf(string $providerInvoiceId, InvoiceProviderCredentials $credentials): ?string
    {
        if (preg_match('/^[1-9][0-9]*$/', $providerInvoiceId) !== 1) {
            return null;
        }

        $response = $this->client->get($this->apiKey($credentials), 'documents/'.rawurlencode($providerInvoiceId).'/download');

        if ($response->status() === 202) {
            return null;
        }

        $contentType = strtolower((string) $response->header('Content-Type'));

        return str_starts_with($contentType, 'application/pdf') ? $response->body() : null;
    }

    /** @return array{status: string}|null */
    public function onlineSzamlaStatus(string $providerInvoiceId, InvoiceProviderCredentials $credentials): ?array
    {
        if (preg_match('/^[1-9][0-9]*$/', $providerInvoiceId) !== 1) {
            return null;
        }

        try {
            $payload = $this->client->get(
                $this->apiKey($credentials),
                'documents/'.rawurlencode($providerInvoiceId).'/online-szamla',
            )->json();
        } catch (BillingoApiException $exception) {
            if ($exception->httpStatus === 404) {
                return ['status' => 'unknown'];
            }

            throw $exception;
        }

        $status = is_array($payload) ? ($payload['status'] ?? null) : null;

        return is_string($status) && preg_match('/^[A-Za-z0-9._-]{1,64}$/', $status) === 1
            ? ['status' => $status]
            : null;
    }

    private function cancelDocument(InvoiceData $invoice, InvoiceData $original, InvoiceProviderCredentials $credentials): InvoiceProviderResult
    {
        if (config('invoicing-billingo.issuance_enabled', false) !== true) {
            throw new UnsupportedInvoiceData(['issuance_disabled']);
        }

        if (
            $invoice->status !== InvoiceStatus::Uncertain
            || $invoice->type !== InvoiceType::Storno
            || ! $this->hasProviderDocumentId($invoice, $original)
            || $original->invoiceNumber === null
        ) {
            throw new UnsupportedInvoiceData(['original_provider_document_id']);
        }

        $apiKey = $this->apiKey($credentials);
        $providerId = (string) $original->providerInvoiceId;
        $current = $this->document($apiKey, $providerId);

        if (
            $current === null
            || ($current['id'] ?? null) !== (int) $providerId
            || ! in_array($current['type'] ?? null, ['invoice', 'modification'], true)
            || ! is_string($current['invoice_number'] ?? null)
            || trim($current['invoice_number']) !== trim($original->invoiceNumber)
            || ! is_bool($current['cancelled'] ?? null)
        ) {
            throw InvoiceProviderRejected::because('original_document_mismatch');
        }

        if ($current['cancelled'] === true) {
            return new InvoiceProviderResult(InvoiceStatus::Uncertain, null, null, 'original_already_cancelled');
        }

        $response = $this->client->post($apiKey, 'documents/'.rawurlencode($providerId).'/cancel', [
            'cancellation_reason' => 'Cancellation requested by the seller',
        ]);
        $document = $response->json();

        if (! is_array($document)) {
            return new InvoiceProviderResult(InvoiceStatus::Uncertain, null, null, 'invalid_provider_response');
        }

        return $this->cancellationResult($document);
    }

    /** @param array<array-key, mixed> $document */
    private function cancels(array $document, int $originalId, ?string $originalNumber): bool
    {
        $id = $document['id'] ?? null;

        if (($document['type'] ?? null) !== 'cancellation' || ! is_int($id) || $id < 1 || $id === $originalId) {
            return false;
        }

        $related = $document['related_documents'] ?? null;

        foreach (is_array($related) ? array_slice($related, 0, 10) : [] as $reference) {
            if (! is_array($reference) || ($reference['id'] ?? null) !== $originalId) {
                continue;
            }

            $referencedNumber = $reference['invoice_number'] ?? null;

            return $referencedNumber === null
                || $originalNumber === null
                || (is_string($referencedNumber) && trim($referencedNumber) === trim($originalNumber));
        }

        return false;
    }

    /** @param array<array-key, mixed> $document */
    private function cancellationResult(array $document): InvoiceProviderResult
    {
        $id = $document['id'] ?? null;
        $number = $document['invoice_number'] ?? null;
        $invoiceDate = $this->parseInvoiceDate($document['invoice_date'] ?? null);

        if (
            ! is_int($id)
            || $id < 1
            || ! is_string($number)
            || trim($number) === ''
            || ($document['type'] ?? null) !== 'cancellation'
            || $invoiceDate === null
        ) {
            return new InvoiceProviderResult(
                InvoiceStatus::Uncertain,
                is_int($id) && $id > 0 ? (string) $id : null,
                null,
                'provider_document_mismatch',
            );
        }

        return new InvoiceProviderResult(InvoiceStatus::Issued, (string) $id, trim($number), invoiceDate: $invoiceDate);
    }

    /** @return array<array-key, mixed>|null */
    private function document(string $apiKey, string $providerId): ?array
    {
        $document = $this->client->get($apiKey, 'documents/'.rawurlencode($providerId))->json();

        return is_array($document) ? $document : null;
    }

    private function hasProviderDocumentId(InvoiceData $invoice, InvoiceData $original): bool
    {
        return $invoice->providerCode === $this->code()
            && $original->providerCode === $this->code()
            && $invoice->originalInvoiceId === $original->id
            && $original->providerInvoiceId !== null
            && preg_match('/^[1-9][0-9]*$/', $original->providerInvoiceId) === 1;
    }

    private function isStornoLocallyReady(InvoiceData $invoice, ?InvoiceData $original, InvoiceProviderCredentials $credentials): bool
    {
        if (
            $original === null
            || $invoice->type !== InvoiceType::Storno
            || $invoice->status !== InvoiceStatus::Draft
            || $credentials->providerCode !== $this->code()
            || $original->status !== InvoiceStatus::Issued
            || $original->invoiceNumber === null
            || ! $this->hasProviderDocumentId($invoice, $original)
        ) {
            return false;
        }

        try {
            return $this->apiKey($credentials) !== '';
        } catch (BillingoApiException) {
            return false;
        }
    }

    private function isDefinitiveRejection(BillingoApiException $exception): bool
    {
        return $exception->httpStatus !== null
            && $exception->httpStatus >= 400
            && $exception->httpStatus < 500
            && ! in_array($exception->httpStatus, [408, 409, 425, 429], true);
    }

    private function assertCredentials(InvoiceProviderCredentials $credentials): void
    {
        if ($credentials->providerCode !== $this->code()) {
            throw new BillingoApiException(null);
        }

        $this->apiKey($credentials);
    }

    private function apiKey(InvoiceProviderCredentials $credentials): string
    {
        if ($credentials->providerCode !== $this->code()) {
            throw new BillingoApiException(null);
        }

        $apiKey = $credentials->secret('api_key');

        if ($apiKey === null || trim($apiKey) === '') {
            throw new BillingoApiException(null);
        }

        return $apiKey;
    }

    private function parseInvoiceDate(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}(?:$|T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})$)/D', $value) !== 1) {
            return null;
        }

        $datePart = substr($value, 0, 10);
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $datePart);
        $errors = \DateTimeImmutable::getLastErrors();

        if ($date === false || $date->format('Y-m-d') !== $datePart || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))) {
            return null;
        }

        return CarbonImmutable::instance($date);
    }

    private function assertOriginalProviderInvoice(InvoiceData $invoice, InvoiceData $original): void
    {
        if (
            $invoice->providerCode !== $this->code()
            || $original->providerCode !== $this->code()
            || $invoice->originalInvoiceId !== $original->id
            || $original->providerInvoiceId === null
            || preg_match('/^[1-9][0-9]*$/', $original->providerInvoiceId) !== 1
        ) {
            throw new UnsupportedInvoiceData(['original_provider_document_id']);
        }
    }
}
