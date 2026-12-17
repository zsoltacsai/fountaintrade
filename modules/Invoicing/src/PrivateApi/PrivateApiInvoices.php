<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\PrivateApi;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\TenantTimezone;
use FountainTrade\Invoicing\Contracts\InvalidInvoice;
use FountainTrade\Invoicing\Contracts\InvoiceData;
use FountainTrade\Invoicing\Contracts\InvoiceStatus;
use FountainTrade\Invoicing\Contracts\PrivateApi\PrivateApiMode;
use FountainTrade\Invoicing\Invoices\DraftInvoices;
use FountainTrade\Invoicing\Invoices\InvoicePdfArchive;
use FountainTrade\Invoicing\Invoices\IssueInvoice;
use FountainTrade\Invoicing\Models\Invoice;
use FountainTrade\Invoicing\Models\PrivateApiRequest;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Psr\Log\LoggerInterface;

final readonly class PrivateApiInvoices
{
    public function __construct(
        private DraftInvoices $drafts,
        private IssueInvoice $issuer,
        private InvoicePdfArchive $pdfArchive,
        private PrivateApiIssueLimiter $issueLimiter,
        private TenantTimezone $timezone,
        private ConnectionInterface $database,
        private LoggerInterface $logger,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     */
    public function create(PrivateApiPrincipal $principal, array $input, string $idempotencyKey): ApiOutcome
    {
        if ($input['currency'] !== $principal->currency) {
            return ApiOutcome::error(422, 'currency_unsupported', 'The currency does not match the tenant currency.');
        }

        $hash = $this->requestHash($input);

        for ($attempt = 0; $attempt < 2; $attempt++) {
            $existing = $this->requestFor($principal, PrivateApiRequest::CREATE, $idempotencyKey);

            if ($existing !== null) {
                return $this->replay($principal, $existing, $hash, $input);
            }

            $sameReference = PrivateApiRequest::query()
                ->where('tenant_id', $principal->tenantId)
                ->where('client_key', $principal->clientKey)
                ->where('external_reference', $input['external_reference'])
                ->first();

            if ($sameReference !== null) {
                if (! hash_equals($sameReference->request_hash, $hash)) {
                    $this->anomaly($principal, 'external_reference_conflict');

                    return ApiOutcome::error(409, 'external_reference_conflict', 'The external reference was already used with a different invoice.', ['invoice_id' => $sameReference->invoice_id], invoiceId: $sameReference->invoice_id);
                }

                return $this->replay($principal, $sameReference, $hash, $input);
            }

            try {
                return $this->createFresh($principal, $input, $idempotencyKey, $hash);
            } catch (UniqueConstraintViolationException) {
                continue;
            }
        }

        return ApiOutcome::error(409, 'request_in_progress', 'An identical request is still being processed.', headers: ['Retry-After' => '2']);
    }

    public function issue(PrivateApiPrincipal $principal, int $invoiceId, string $idempotencyKey): ApiOutcome
    {
        $owned = $this->ownedRequest($principal, $invoiceId);

        if ($owned === null) {
            return $this->invoiceNotFound();
        }

        $hash = hash('sha256', 'issue:'.$invoiceId);
        $replayed = false;

        for ($attempt = 0; $attempt < 2; $attempt++) {
            $existing = $this->requestFor($principal, PrivateApiRequest::ISSUE, $idempotencyKey);

            if ($existing === null) {
                try {
                    PrivateApiRequest::query()->create([
                        'tenant_id' => $principal->tenantId,
                        'client_key' => $principal->clientKey,
                        'operation' => PrivateApiRequest::ISSUE,
                        'idempotency_key' => $idempotencyKey,
                        'external_reference' => null,
                        'request_hash' => $hash,
                        'invoice_id' => $invoiceId,
                    ]);

                    break;
                } catch (UniqueConstraintViolationException) {
                    continue;
                }
            }

            if (! hash_equals($existing->request_hash, $hash)) {
                $this->anomaly($principal, 'idempotency_conflict');

                return ApiOutcome::error(409, 'idempotency_conflict', 'The idempotency key was already used with a different request.');
            }

            $replayed = true;

            break;
        }

        $invoice = Invoice::query()->find($invoiceId);

        if ($invoice === null) {
            return $this->invoiceNotFound();
        }

        $outcome = $this->performIssue($principal, $invoice, $owned->external_reference);
        $this->recordResponseStatus($principal, PrivateApiRequest::ISSUE, $idempotencyKey, $outcome->status);

        return $replayed ? $outcome->asReplay() : $outcome;
    }

    public function show(PrivateApiPrincipal $principal, int $invoiceId): ApiOutcome
    {
        $owned = $this->ownedRequest($principal, $invoiceId);
        $invoice = $owned === null ? null : Invoice::query()->with('lines')->find($invoiceId);

        if ($owned === null || $invoice === null) {
            return $this->invoiceNotFound();
        }

        return ApiOutcome::ok(200, ['data' => InvoiceResource::from($invoice->toData(), $owned->external_reference)], $invoice->id);
    }

    public function pdf(PrivateApiPrincipal $principal, int $invoiceId): ApiOutcome|string
    {
        $owned = $this->ownedRequest($principal, $invoiceId);
        $invoice = $owned === null ? null : Invoice::query()->find($invoiceId);

        if ($owned === null || $invoice === null) {
            return $this->invoiceNotFound();
        }

        $contents = $invoice->pdf_path === null ? null : $this->pdfArchive->contents($invoice);

        if ($contents === null) {
            return ApiOutcome::error(404, 'pdf_not_available', 'The PDF is not available.', invoiceId: $invoice->id);
        }

        return $contents;
    }

    public function findByReference(PrivateApiPrincipal $principal, string $reference): ApiOutcome
    {
        $owned = PrivateApiRequest::query()
            ->where('tenant_id', $principal->tenantId)
            ->where('client_key', $principal->clientKey)
            ->where('operation', PrivateApiRequest::CREATE)
            ->where('external_reference', $reference)
            ->first();
        $invoice = $owned?->invoice_id === null ? null : Invoice::query()->with('lines')->find($owned->invoice_id);

        if ($owned === null || $invoice === null) {
            return $this->invoiceNotFound();
        }

        return ApiOutcome::ok(200, ['data' => InvoiceResource::from($invoice->toData(), $owned->external_reference)], $invoice->id);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{buyer_name: string, buyer_tax_number?: string|null, buyer_country_code: string, buyer_postal_code?: string|null, buyer_city?: string|null, buyer_address_line?: string|null, buyer_street?: string|null, buyer_house_number?: string|null, buyer_email?: string|null, buyer_eu_vat_number?: string|null, buyer_taxpayer_status?: string|null}
     */
    private static function buyer(array $input): array
    {
        $buyer = [
            'buyer_name' => (string) $input['buyer_name'],
            'buyer_country_code' => (string) $input['buyer_country_code'],
        ];

        foreach (['buyer_tax_number', 'buyer_postal_code', 'buyer_city', 'buyer_address_line', 'buyer_street', 'buyer_house_number', 'buyer_email', 'buyer_eu_vat_number', 'buyer_taxpayer_status'] as $field) {
            if (array_key_exists($field, $input)) {
                $buyer[$field] = $input[$field] === null ? null : (string) $input[$field];
            }
        }

        return $buyer;
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function createFresh(PrivateApiPrincipal $principal, array $input, string $idempotencyKey, string $hash): ApiOutcome
    {
        try {
            $invoice = $this->database->transaction(function () use ($principal, $input, $idempotencyKey, $hash): InvoiceData {
                $row = PrivateApiRequest::query()->create([
                    'tenant_id' => $principal->tenantId,
                    'client_key' => $principal->clientKey,
                    'operation' => PrivateApiRequest::CREATE,
                    'idempotency_key' => $idempotencyKey,
                    'external_reference' => $input['external_reference'],
                    'request_hash' => $hash,
                ]);

                $invoice = $this->drafts->create(
                    buyer: self::buyer($input),
                    lines: $input['lines'],
                    note: $input['note'] ?? null,
                    actorId: $principal->userId,
                    documentTerms: $this->documentTerms($principal, $input),
                );

                $expected = $input['expected_totals'] ?? null;

                if (is_array($expected) && ($expected['net'] !== $invoice->netTotal || $expected['vat'] !== $invoice->vatTotal || $expected['gross'] !== $invoice->grossTotal)) {
                    throw new TotalsMismatch($invoice->netTotal, $invoice->vatTotal, $invoice->grossTotal);
                }

                $row->forceFill(['invoice_id' => $invoice->id, 'response_status' => 201])->save();

                return $invoice;
            });
        } catch (TotalsMismatch $mismatch) {
            return ApiOutcome::error(422, 'totals_mismatch', 'The computed totals differ from the expected totals.', [
                'net' => (string) $mismatch->net,
                'vat' => (string) $mismatch->vat,
                'gross' => (string) $mismatch->gross,
            ]);
        } catch (InvalidInvoice) {
            return ApiOutcome::error(422, 'validation_failed', 'The invoice input is not valid.');
        }

        if (($input['issue'] ?? false) === true) {
            $model = Invoice::query()->find($invoice->id);

            $outcome = $model === null ? $this->invoiceNotFound() : $this->performIssue($principal, $model, (string) $input['external_reference']);
            $this->recordResponseStatus($principal, PrivateApiRequest::CREATE, $idempotencyKey, $outcome->status);

            return $outcome;
        }

        return ApiOutcome::ok(201, ['data' => InvoiceResource::from($invoice, (string) $input['external_reference'])], $invoice->id);
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function replay(PrivateApiPrincipal $principal, PrivateApiRequest $row, string $hash, array $input): ApiOutcome
    {
        if (! hash_equals($row->request_hash, $hash)) {
            $this->anomaly($principal, 'idempotency_conflict');

            return ApiOutcome::error(409, 'idempotency_conflict', 'The idempotency key was already used with a different request.', ['invoice_id' => $row->invoice_id], invoiceId: $row->invoice_id);
        }

        $invoice = $row->invoice_id === null ? null : Invoice::query()->with('lines')->find($row->invoice_id);

        if ($invoice === null) {
            return ApiOutcome::error(409, 'request_in_progress', 'An identical request is still being processed.', headers: ['Retry-After' => '2']);
        }

        if (($input['issue'] ?? false) === true && $invoice->status === InvoiceStatus::Draft) {
            return $this->performIssue($principal, $invoice, $row->external_reference)->asReplay();
        }

        $status = ($input['issue'] ?? false) === true && $invoice->status === InvoiceStatus::Uncertain ? 202 : 200;

        return ApiOutcome::ok($status, ['data' => InvoiceResource::from($invoice->toData(), $row->external_reference)], $invoice->id, replayed: true);
    }

    private function performIssue(PrivateApiPrincipal $principal, Invoice $invoice, ?string $externalReference): ApiOutcome
    {
        if ($principal->mode !== PrivateApiMode::Live) {
            return ApiOutcome::error(409, 'sandbox_mode', 'The token is in sandbox mode and cannot issue invoices.', ['invoice_id' => $invoice->id], invoiceId: $invoice->id);
        }

        if ($invoice->status === InvoiceStatus::Draft) {
            $retryAfter = $this->issueLimiter->claim($principal);

            if ($retryAfter !== null) {
                return ApiOutcome::error(429, 'rate_limited', 'Too many issue attempts.', headers: ['Retry-After' => (string) $retryAfter], invoiceId: $invoice->id);
            }
        }

        $operationKey = 'pa:'.hash('sha256', $principal->tenantId.':'.$invoice->id);

        try {
            $data = $this->issuer->issue($invoice, $operationKey, $principal->userId);
        } catch (InvalidInvoice $exception) {
            if ($exception->reason === 'legacy_provider_retired') {
                return ApiOutcome::error(409, 'legacy_provider_retired', 'The configured invoice provider can no longer issue new invoices.', ['invoice_id' => $invoice->id], invoiceId: $invoice->id);
            }

            $details = ['invoice_id' => $invoice->id];

            if ($exception->reference !== null) {
                $details['error_reference'] = $exception->reference;
            }

            return ApiOutcome::error(409, 'issuing_unavailable', 'The invoice cannot be issued right now.', $details, invoiceId: $invoice->id);
        }

        $resource = ['data' => InvoiceResource::from($data, $externalReference)];

        return match ($data->status) {
            InvoiceStatus::Issued => ApiOutcome::ok(200, $resource, $invoice->id),
            InvoiceStatus::Uncertain => ApiOutcome::ok(202, $resource, $invoice->id),
            InvoiceStatus::Draft => ApiOutcome::error(409, 'issuing_unavailable', 'The invoice cannot be issued right now.', ['invoice_id' => $invoice->id], invoiceId: $invoice->id),
        };
    }

    private function recordResponseStatus(PrivateApiPrincipal $principal, string $operation, string $key, int $status): void
    {
        PrivateApiRequest::query()
            ->where('tenant_id', $principal->tenantId)
            ->where('client_key', $principal->clientKey)
            ->where('operation', $operation)
            ->where('idempotency_key', $key)
            ->update(['response_status' => $status]);
    }

    private function requestFor(PrivateApiPrincipal $principal, string $operation, string $key): ?PrivateApiRequest
    {
        return PrivateApiRequest::query()
            ->where('tenant_id', $principal->tenantId)
            ->where('client_key', $principal->clientKey)
            ->where('operation', $operation)
            ->where('idempotency_key', $key)
            ->first();
    }

    private function ownedRequest(PrivateApiPrincipal $principal, int $invoiceId): ?PrivateApiRequest
    {
        return PrivateApiRequest::query()
            ->where('tenant_id', $principal->tenantId)
            ->where('client_key', $principal->clientKey)
            ->where('operation', PrivateApiRequest::CREATE)
            ->where('invoice_id', $invoiceId)
            ->first();
    }

    private function invoiceNotFound(): ApiOutcome
    {
        return ApiOutcome::error(404, 'invoice_not_found', 'The invoice was not found.');
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function documentTerms(PrivateApiPrincipal $principal, array $input): array
    {
        $terms = ['invoice_date' => CarbonImmutable::now($this->timezone->forTenant($principal->tenantId))->toDateString()];

        foreach (['fulfillment_date', 'due_date', 'payment_method', 'language_code', 'appearance', 'cash_accounting'] as $field) {
            if (isset($input[$field])) {
                $terms[$field] = $input[$field];
            }
        }

        return $terms;
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function requestHash(array $input): string
    {
        $input['issue'] = ($input['issue'] ?? false) === true;

        return hash('sha256', json_encode($this->canonical($input), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    private function canonical(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        $value = array_map(fn (mixed $item): mixed => $this->canonical($item), $value);

        if (! array_is_list($value)) {
            ksort($value);
        }

        return $value;
    }

    private function anomaly(PrivateApiPrincipal $principal, string $code): void
    {
        $this->logger->warning('invoicing.private_api.anomaly', [
            'code' => $code,
            'key_id' => $principal->keyId,
            'grant_id' => $principal->grantId,
            'tenant_id' => $principal->tenantId,
        ]);
    }
}
