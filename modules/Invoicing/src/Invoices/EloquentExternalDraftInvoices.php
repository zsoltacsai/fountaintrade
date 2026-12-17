<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Invoices;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantDirectory;
use FountainTrade\Core\Contracts\Tenancy\TenantTimezone;
use FountainTrade\Invoicing\Contracts\ExternalDraftInvoices;
use FountainTrade\Invoicing\Contracts\ExternalDraftRejected;
use FountainTrade\Invoicing\Contracts\ExternalDraftResult;
use FountainTrade\Invoicing\Contracts\ExternalInvoiceDraft;
use FountainTrade\Invoicing\Contracts\ExternalInvoiceLine;
use FountainTrade\Invoicing\Contracts\InvalidInvoice;
use FountainTrade\Invoicing\Models\Invoice;
use FountainTrade\Invoicing\Models\PrivateApiRequest;
use FountainTrade\Invoicing\PrivateApi\InvoiceInputInvalid;
use FountainTrade\Invoicing\PrivateApi\InvoiceInputValidator;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

final readonly class EloquentExternalDraftInvoices implements ExternalDraftInvoices
{
    public const string PERMISSION = 'invoicing.invoices.manage';

    public const string CLIENT_PREFIX = 'EXT:';

    private const string SOURCE_PATTERN = '/^[a-z0-9][a-z0-9._-]{1,31}$/';

    public function __construct(
        private DraftInvoices $drafts,
        private InvoiceInputValidator $validator,
        private TenantContext $tenantContext,
        private TenantDirectory $tenants,
        private TenantTimezone $timezone,
        private ConnectionInterface $database,
    ) {}

    public function create(ExternalInvoiceDraft $draft): ExternalDraftResult
    {
        $tenantId = $this->authorizedTenantId();
        $clientKey = $this->clientKey($draft->source);
        $input = $this->validated($draft);

        $summary = $this->tenants->find($tenantId)?->summary;

        if ($summary === null) {
            throw ExternalDraftRejected::because('unknown_tenant');
        }

        if ($input['currency'] !== $summary->currencyCode) {
            throw ExternalDraftRejected::because('currency_unsupported');
        }

        $hash = $this->requestHash($input);

        for ($attempt = 0; $attempt < 2; $attempt++) {
            $existing = $this->row($tenantId, $clientKey, $draft->reference);

            if ($existing !== null) {
                return $this->replay($existing, $hash);
            }

            try {
                return $this->createFresh($tenantId, $clientKey, $input, $hash);
            } catch (UniqueConstraintViolationException) {
                continue;
            }
        }

        throw ExternalDraftRejected::because('request_in_progress');
    }

    public function find(string $source, string $reference): ?ExternalDraftResult
    {
        $tenantId = $this->authorizedTenantId();
        $row = $this->row($tenantId, $this->clientKey($source), $reference);

        if ($row === null || $row->invoice_id === null) {
            return null;
        }

        $invoice = Invoice::query()->find($row->invoice_id);

        return $invoice === null ? null : new ExternalDraftResult($invoice->id, $invoice->status, false);
    }

    private function authorizedTenantId(): int
    {
        $current = $this->tenantContext->currentTenantId();

        if ($current === null || $current === '') {
            throw MissingTenantContext::forModel(Invoice::class);
        }

        if (Auth::check()) {
            Gate::authorize(self::PERMISSION);
        }

        return (int) $current;
    }

    private function clientKey(string $source): string
    {
        if (preg_match(self::SOURCE_PATTERN, $source) !== 1) {
            throw ExternalDraftRejected::because('invalid_source');
        }

        return self::CLIENT_PREFIX.$source;
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(ExternalInvoiceDraft $draft): array
    {
        $input = [
            'external_reference' => $draft->reference,
            'currency' => $draft->currency,
            'buyer_name' => $draft->buyerName,
            'buyer_country_code' => $draft->buyerCountryCode,
            'buyer_tax_number' => $draft->buyerTaxNumber,
            'buyer_postal_code' => $draft->buyerPostalCode,
            'buyer_city' => $draft->buyerCity,
            'buyer_address_line' => $draft->buyerAddressLine,
            'buyer_email' => $draft->buyerEmail,
            'buyer_eu_vat_number' => $draft->buyerEuVatNumber,
            'buyer_taxpayer_status' => $draft->buyerTaxpayerStatus,
            'note' => $draft->note,
            'fulfillment_date' => $draft->fulfillmentDate,
            'due_date' => $draft->dueDate,
            'payment_method' => $draft->paymentMethod,
            'language_code' => $draft->languageCode,
            'lines' => array_map(static fn (ExternalInvoiceLine $line): array => [
                'description' => $line->description,
                'quantity' => $line->quantity,
                'unit_price' => $line->unitPrice,
                'vat_rate_bp' => $line->vatRateBasisPoints,
                'unit' => $line->unit,
                'vat_rate_code' => $line->vatRateCode,
            ], array_values($draft->lines)),
        ];

        try {
            return $this->validator->validate($input);
        } catch (InvoiceInputInvalid $invalid) {
            throw ExternalDraftRejected::because($invalid->errorCode, $invalid->details);
        }
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function createFresh(int $tenantId, string $clientKey, array $input, string $hash): ExternalDraftResult
    {
        try {
            $invoice = $this->database->transaction(function () use ($tenantId, $clientKey, $input, $hash): Invoice {
                $row = PrivateApiRequest::query()->create([
                    'tenant_id' => $tenantId,
                    'client_key' => $clientKey,
                    'operation' => PrivateApiRequest::CREATE,
                    'idempotency_key' => 'ext:'.hash('sha256', (string) $input['external_reference']),
                    'external_reference' => $input['external_reference'],
                    'request_hash' => $hash,
                ]);

                $data = $this->drafts->create(
                    buyer: $this->buyer($input),
                    lines: $input['lines'],
                    note: $input['note'] ?? null,
                    actorId: Auth::id() === null ? null : (int) Auth::id(),
                    documentTerms: $this->documentTerms($tenantId, $input),
                );

                $row->forceFill(['invoice_id' => $data->id, 'response_status' => 201])->save();

                return Invoice::query()->findOrFail($data->id);
            });
        } catch (InvalidInvoice $invalid) {
            throw ExternalDraftRejected::because('invoice_rejected', ['reason' => $invalid->reason]);
        }

        return new ExternalDraftResult($invoice->id, $invoice->status, true);
    }

    private function replay(PrivateApiRequest $row, string $hash): ExternalDraftResult
    {
        if (! hash_equals($row->request_hash, $hash)) {
            throw ExternalDraftRejected::because('reference_conflict', ['invoice_id' => (string) $row->invoice_id]);
        }

        $invoice = $row->invoice_id === null ? null : Invoice::query()->find($row->invoice_id);

        if ($invoice === null) {
            throw ExternalDraftRejected::because('request_in_progress');
        }

        return new ExternalDraftResult($invoice->id, $invoice->status, false);
    }

    private function row(int $tenantId, string $clientKey, string $reference): ?PrivateApiRequest
    {
        return PrivateApiRequest::query()
            ->where('tenant_id', $tenantId)
            ->where('client_key', $clientKey)
            ->where('operation', PrivateApiRequest::CREATE)
            ->where('external_reference', $reference)
            ->first();
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{buyer_name: string, buyer_tax_number?: string|null, buyer_country_code: string, buyer_postal_code?: string|null, buyer_city?: string|null, buyer_address_line?: string|null, buyer_email?: string|null, buyer_eu_vat_number?: string|null, buyer_taxpayer_status?: string|null}
     */
    private function buyer(array $input): array
    {
        $buyer = [
            'buyer_name' => (string) $input['buyer_name'],
            'buyer_country_code' => (string) $input['buyer_country_code'],
        ];

        foreach (['buyer_tax_number', 'buyer_postal_code', 'buyer_city', 'buyer_address_line', 'buyer_email', 'buyer_eu_vat_number', 'buyer_taxpayer_status'] as $field) {
            if (array_key_exists($field, $input)) {
                $buyer[$field] = $input[$field] === null ? null : (string) $input[$field];
            }
        }

        return $buyer;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function documentTerms(int $tenantId, array $input): array
    {
        $terms = ['invoice_date' => CarbonImmutable::now($this->timezone->forTenant($tenantId))->toDateString()];

        foreach (['fulfillment_date', 'due_date', 'payment_method', 'language_code'] as $field) {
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
}
