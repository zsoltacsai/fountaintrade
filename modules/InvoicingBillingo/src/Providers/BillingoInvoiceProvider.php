<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingBillingo\Providers;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Vat\VatRateResolver;
use FountainTrade\Core\Contracts\Vat\VatTreatment;
use FountainTrade\Invoicing\Contracts\InvoiceData;
use FountainTrade\Invoicing\Contracts\InvoiceOperation;
use FountainTrade\Invoicing\Contracts\InvoiceProvider;
use FountainTrade\Invoicing\Contracts\InvoiceProviderCredentials;
use FountainTrade\Invoicing\Contracts\InvoiceProviderPreflight;
use FountainTrade\Invoicing\Contracts\InvoiceProviderResult;
use FountainTrade\Invoicing\Contracts\InvoiceStatus;
use FountainTrade\Invoicing\Contracts\InvoiceType;
use FountainTrade\InvoicingBillingo\Client\BillingoApiException;
use FountainTrade\InvoicingBillingo\Client\BillingoClient;
use FountainTrade\InvoicingBillingo\Services\BillingoDocumentMapper;
use LogicException;

final readonly class BillingoInvoiceProvider implements InvoiceProvider, InvoiceProviderPreflight
{
    public function __construct(
        private BillingoClient $client,
        private BillingoDocumentMapper $mapper,
        private VatRateResolver $vatRates,
    ) {}

    public function code(): string
    {
        return 'billingo';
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
        throw new UnsupportedInvoiceData(['provider_issue_disabled_until_invoice_date_and_seller_snapshot_are_supported']);
    }

    public function enqueue(InvoiceData $invoice, InvoiceOperation $operation, string $operationKey): void
    {
        throw new LogicException('Billingo provider operations are synchronous.');
    }

    public function supportsOperation(InvoiceOperation $operation): bool
    {
        return false;
    }

    public function isLocallyReady(
        InvoiceData $invoice,
        InvoiceOperation $operation,
        ?InvoiceData $original,
        InvoiceProviderCredentials $credentials,
    ): bool {
        if (
            $operation !== InvoiceOperation::Issue
            || $original !== null
            || $invoice->status !== InvoiceStatus::Draft
            || $invoice->type !== InvoiceType::Normal
            || ($invoice->providerCode !== null && $invoice->providerCode !== $this->code())
            || $credentials->providerCode !== $this->code()
            || $invoice->seller === null
            || $invoice->invoiceDate === null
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
        $this->assertCredentials($credentials);
        $this->assertOriginalProviderInvoice($invoice, $original);

        throw new UnsupportedInvoiceData(['partner_id', 'block_id', 'fulfillment_date', 'due_date', 'payment_method', 'language']);
    }

    public function reconcile(InvoiceData $invoice, InvoiceProviderCredentials $credentials, string $operationKey): InvoiceProviderResult
    {
        $apiKey = $this->apiKey($credentials);

        try {
            $response = $this->client->get($apiKey, 'documents/vendor/'.rawurlencode($operationKey));
        } catch (BillingoApiException $exception) {
            if ($exception->httpStatus === 404) {
                return new InvoiceProviderResult(InvoiceStatus::Uncertain, null, null, 'document_not_found');
            }

            throw $exception;
        }

        $document = $response->json();

        if (! is_array($document)) {
            return new InvoiceProviderResult(InvoiceStatus::Uncertain, null, null, 'invalid_provider_response');
        }

        $id = $document['id'] ?? null;
        $number = $document['invoice_number'] ?? null;
        $type = $document['type'] ?? null;
        $cancelled = $document['cancelled'] ?? null;
        $expectedType = match ($invoice->type) {
            InvoiceType::Normal => 'invoice',
            InvoiceType::Modification => 'modification',
            InvoiceType::Storno => 'cancellation',
        };

        if (! is_int($id) || $id < 1 || ! is_string($number) || trim($number) === '' || ! in_array($type, ['invoice', 'modification', 'cancellation'], true) || $cancelled !== false) {
            return new InvoiceProviderResult(InvoiceStatus::Uncertain, is_int($id) && $id > 0 ? (string) $id : null, null, 'document_not_issued');
        }

        if ($type !== $expectedType) {
            return new InvoiceProviderResult(InvoiceStatus::Uncertain, (string) $id, null, 'document_type_mismatch');
        }

        $invoiceDate = $this->parseInvoiceDate($document['invoice_date'] ?? null);

        if ($invoiceDate === null) {
            return new InvoiceProviderResult(InvoiceStatus::Uncertain, (string) $id, null, 'invalid_invoice_date');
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

        $payload = $this->client->get(
            $this->apiKey($credentials),
            'documents/'.rawurlencode($providerInvoiceId).'/online-szamla',
        )->json();

        $status = is_array($payload) ? ($payload['status'] ?? null) : null;

        return is_string($status) && preg_match('/^[A-Za-z0-9._-]{1,64}$/', $status) === 1
            ? ['status' => $status]
            : null;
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
        if (! is_string($value)) {
            return null;
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        $errors = \DateTimeImmutable::getLastErrors();

        if ($date === false || $date->format('Y-m-d') !== $value || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))) {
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
