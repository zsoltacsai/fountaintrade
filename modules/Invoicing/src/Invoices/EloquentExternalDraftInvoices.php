<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Invoices;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\TenantDirectory;
use FountainTrade\Core\Contracts\Tenancy\TenantTimezone;
use FountainTrade\Invoicing\Contracts\ExternalDraftInvoices;
use FountainTrade\Invoicing\Contracts\ExternalDraftRejected;
use FountainTrade\Invoicing\Contracts\ExternalDraftResult;
use FountainTrade\Invoicing\Contracts\ExternalInvoiceDraft;
use FountainTrade\Invoicing\Contracts\ExternalInvoiceLine;
use FountainTrade\Invoicing\Contracts\InvalidInvoice;
use FountainTrade\Invoicing\Models\Invoice;
use FountainTrade\Invoicing\PrivateApi\InvoiceInputInvalid;
use FountainTrade\Invoicing\PrivateApi\InvoiceInputValidator;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;

final readonly class EloquentExternalDraftInvoices implements ExternalDraftInvoices
{
    private const string SOURCE_PATTERN = '/^[a-z0-9][a-z0-9._-]{1,31}$/';

    public function __construct(
        private DraftInvoices $drafts,
        private InvoiceInputValidator $validator,
        private ExternalDraftGate $gate,
        private TenantDirectory $tenants,
        private TenantTimezone $timezone,
        private ConnectionInterface $database,
    ) {}

    public function create(ExternalInvoiceDraft $draft): ExternalDraftResult
    {
        $tenantId = $this->gate->tenantId();
        $source = $this->source($draft->source);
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
            $existing = $this->existing($tenantId, $source, $draft->reference);

            if ($existing !== null) {
                return $this->replay($existing, $hash);
            }

            try {
                return $this->createFresh($tenantId, $source, $input, $hash);
            } catch (UniqueConstraintViolationException) {
                continue;
            }
        }

        throw ExternalDraftRejected::because('request_in_progress');
    }

    public function find(string $source, string $reference): ?ExternalDraftResult
    {
        $tenantId = $this->gate->tenantId();
        $invoice = $this->existing($tenantId, $this->source($source), $reference);

        return $invoice === null ? null : new ExternalDraftResult($invoice->id, $invoice->status, false);
    }

    private function source(string $source): string
    {
        if (preg_match(self::SOURCE_PATTERN, $source) !== 1) {
            throw ExternalDraftRejected::because('invalid_source');
        }

        return $source;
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
            'expected_totals' => $draft->expectedTotals,
            'lines' => array_map(static fn (ExternalInvoiceLine $line): array => [
                'description' => $line->description,
                'quantity' => $line->quantity,
                'unit_price' => $line->unitPrice,
                'vat_rate_bp' => $line->vatRateBasisPoints,
                'unit' => $line->unit,
                'vat_rate_code' => $line->vatRateCode,
            ], $draft->lines),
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
    private function createFresh(int $tenantId, string $source, array $input, string $hash): ExternalDraftResult
    {
        try {
            $invoice = $this->database->transaction(function () use ($tenantId, $source, $input, $hash): Invoice {
                $data = $this->drafts->create(
                    buyer: $this->buyer($input),
                    lines: $input['lines'],
                    note: $input['note'] ?? null,
                    actorId: Auth::id() === null ? null : (int) Auth::id(),
                    documentTerms: $this->documentTerms($tenantId, $input),
                );

                $expected = $input['expected_totals'] ?? null;

                if (is_array($expected) && ($expected['net'] !== $data->netTotal || $expected['vat'] !== $data->vatTotal || $expected['gross'] !== $data->grossTotal)) {
                    throw ExternalDraftRejected::because('totals_mismatch', ['net' => (string) $data->netTotal, 'vat' => (string) $data->vatTotal, 'gross' => (string) $data->grossTotal]);
                }

                Invoice::query()->whereKey($data->id)->update([
                    'external_source' => $source,
                    'external_reference' => $input['external_reference'],
                    'external_hash' => $hash,
                ]);

                return Invoice::query()->findOrFail($data->id);
            });
        } catch (InvalidInvoice $invalid) {
            throw ExternalDraftRejected::because('invoice_rejected', ['reason' => $invalid->reason]);
        }

        return new ExternalDraftResult($invoice->id, $invoice->status, true);
    }

    private function replay(Invoice $invoice, string $hash): ExternalDraftResult
    {
        if (! hash_equals((string) $invoice->external_hash, $hash)) {
            throw ExternalDraftRejected::because('reference_conflict', ['invoice_id' => (string) $invoice->id]);
        }

        return new ExternalDraftResult($invoice->id, $invoice->status, false);
    }

    private function existing(int $tenantId, string $source, string $reference): ?Invoice
    {
        return Invoice::query()
            ->where('tenant_id', $tenantId)
            ->where('external_source', $source)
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
