<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Invoices;

use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Money\Money;
use FountainTrade\Core\Contracts\Money\RoundingRule;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantDirectory;
use FountainTrade\Core\Contracts\Tenancy\TenantTimezone;
use FountainTrade\Core\Contracts\Vat\VatCalculator;
use FountainTrade\Core\Contracts\Vat\VatRateResolver;
use FountainTrade\Core\Contracts\Vat\VatTreatment;
use FountainTrade\Invoicing\Contracts\Country\ExchangeRateResolver;
use FountainTrade\Invoicing\Contracts\Country\ExchangeRateUnavailable;
use FountainTrade\Invoicing\Contracts\Country\ManualExchangeRate;
use FountainTrade\Invoicing\Contracts\Country\TaxCurrencyConverter;
use FountainTrade\Invoicing\Contracts\Country\VatSummaryLine;
use FountainTrade\Invoicing\Contracts\InvalidInvoice;
use FountainTrade\Invoicing\Contracts\InvoiceData;
use FountainTrade\Invoicing\Contracts\InvoiceStatus;
use FountainTrade\Invoicing\Contracts\InvoiceType;
use FountainTrade\Invoicing\Events\InvoiceDeleted;
use FountainTrade\Invoicing\Events\InvoiceDrafted;
use FountainTrade\Invoicing\Events\InvoiceUpdated;
use FountainTrade\Invoicing\Models\Invoice;
use FountainTrade\Invoicing\Models\InvoiceLine;
use Illuminate\Support\Facades\DB;

final readonly class DraftInvoices
{
    public const string MAX_LINE_NET_MAJOR = '99999999999';

    public const string MAX_INVOICE_GROSS_MAJOR = '999999999999';

    public function __construct(
        private TenantContext $tenantContext,
        private TenantDirectory $tenants,
        private VatCalculator $vat,
        private VatRateResolver $vatRates,
        private TenantTimezone $timezones,
    ) {}

    /**
     * @param  array{buyer_name: string, buyer_tax_number?: string|null, buyer_country_code: string, buyer_postal_code?: string|null, buyer_city?: string|null, buyer_state?: string|null, buyer_address_line?: string|null, buyer_street?: string|null, buyer_house_number?: string|null, buyer_email?: string|null, buyer_eu_vat_number?: string|null, buyer_taxpayer_status?: string|null}  $buyer
     * @param  list<array{description: string, quantity: string, unit_price: string, vat_rate_bp: int, unit?: string|null, vat_rate_code?: string|null}>  $lines
     * @param  array<string, mixed>  $documentTerms
     */
    public function create(
        array $buyer,
        array $lines,
        ?string $note,
        ?int $actorId,
        InvoiceType $type = InvoiceType::Normal,
        ?int $originalInvoiceId = null,
        array $documentTerms = [],
    ): InvoiceData {
        $rateDate = CarbonImmutable::parse($documentTerms['invoice_date'] ?? $this->today());
        $tenantId = (int) ($this->tenantContext->currentTenantId() ?? 0);
        $original = $type !== InvoiceType::Normal && $originalInvoiceId !== null ? Invoice::query()->where('tenant_id', $tenantId)->find($originalInvoiceId) : null;

        if ($type !== InvoiceType::Normal && $original === null) {
            throw InvalidInvoice::originalNotIssued();
        }

        $currency = $original instanceof Invoice ? $original->currency_code : $this->requestedCurrency($documentTerms);
        $exchange = $original === null ? $this->exchangeAttributes($currency, $documentTerms) : [];
        $prepared = $this->prepareLines($lines, $currency, $buyer['buyer_country_code'], $rateDate);
        $totals = $this->totals($prepared, $currency);
        $connection = DB::connection();

        $invoice = $connection->transaction(function () use ($connection, $buyer, $prepared, $totals, $currency, $exchange, $note, $actorId, $type, $originalInvoiceId, $documentTerms, $tenantId): Invoice {
            $original = null;

            if ($type === InvoiceType::Normal && $originalInvoiceId !== null) {
                throw InvalidInvoice::originalNotIssued();
            }

            if ($type !== InvoiceType::Normal) {
                $original = Invoice::query()->where('tenant_id', $tenantId)->lockForUpdate()->find($originalInvoiceId);

                if ($original === null || $original->status !== InvoiceStatus::Issued || $original->invoice_type === InvoiceType::Storno) {
                    throw InvalidInvoice::originalNotIssued();
                }

                $this->assertCanBeCorrected($original, $type);
            }

            $invoice = Invoice::query()->create([
                ...$this->buyerAttributes($buyer),
                'status' => InvoiceStatus::Draft,
                'invoice_type' => $type,
                'original_invoice_id' => $originalInvoiceId,
                'provider_code' => $original?->provider_code,
                'seller_snapshot' => $original?->seller_snapshot,
                ...$this->documentTermAttributes($documentTerms, $original),
                ...$exchange,
                'currency_code' => $currency,
                'net_total' => $totals['net']->minorAmount(),
                'vat_total' => $totals['vat']->minorAmount(),
                'gross_total' => $totals['gross']->minorAmount(),
                'note' => $note,
                'actor_id' => $actorId,
            ]);

            $this->writeLines($invoice, $prepared);
            $this->storeTaxCurrencyTotal($invoice);

            $connection->afterCommit(static fn () => event(new InvoiceDrafted(
                tenantId: $invoice->tenant_id,
                invoiceId: $invoice->id,
                buyerName: $invoice->buyer_name,
                currencyCode: $invoice->currency_code,
                netTotal: $invoice->net_total,
                vatTotal: $invoice->vat_total,
                grossTotal: $invoice->gross_total,
                actorId: $actorId,
                occurredAt: $invoice->created_at->toImmutable(),
            )));

            return $invoice;
        });

        return $invoice->load('lines')->toData();
    }

    private function today(): string
    {
        return CarbonImmutable::now($this->timezones->current())->toDateString();
    }

    private function assertCanBeCorrected(Invoice $original, InvoiceType $correction): void
    {
        $related = Invoice::query()
            ->where('original_invoice_id', $original->id)
            ->whereIn('invoice_type', [InvoiceType::Storno->value, InvoiceType::Modification->value])
            ->get(['invoice_type', 'status']);

        foreach ($related as $other) {
            $isOpen = $other->status !== InvoiceStatus::Issued;

            if ($other->invoice_type === InvoiceType::Storno) {
                throw $correction === InvoiceType::Storno ? InvalidInvoice::alreadyIssued() : InvalidInvoice::originalCancelled();
            }

            if ($isOpen) {
                throw InvalidInvoice::correctionInProgress();
            }

            if ($correction === InvoiceType::Storno) {
                throw InvalidInvoice::originalModified();
            }
        }
    }

    public function createStorno(Invoice $original, ?int $actorId): InvoiceData
    {
        $connection = DB::connection();

        $storno = $connection->transaction(function () use ($connection, $original, $actorId): Invoice {
            $original = Invoice::query()->where('tenant_id', (int) ($this->tenantContext->currentTenantId() ?? 0))->with('lines')->lockForUpdate()->findOrFail($original->id);

            if ($original->status !== InvoiceStatus::Issued || $original->invoice_type === InvoiceType::Storno) {
                throw InvalidInvoice::originalNotIssued();
            }

            $stornoExists = Invoice::query()
                ->where('original_invoice_id', $original->id)
                ->where('invoice_type', InvoiceType::Storno->value)
                ->exists();

            if ($stornoExists) {
                throw InvalidInvoice::alreadyIssued();
            }

            $this->assertCanBeCorrected($original, InvoiceType::Storno);

            $storno = Invoice::query()->create([
                'status' => InvoiceStatus::Draft,
                'invoice_type' => InvoiceType::Storno,
                'original_invoice_id' => $original->id,
                'provider_code' => $original->provider_code,
                'seller_snapshot' => $original->seller_snapshot,
                'invoice_date' => $this->today(),
                'fulfillment_date' => $original->fulfillment_date,
                'due_date' => $original->due_date,
                'payment_method' => $original->payment_method,
                'language_code' => $original->language_code,
                'appearance' => $original->appearance,
                'cash_accounting' => $original->cash_accounting,
                'exchange_rate' => $original->exchange_rate,
                'exchange_rate_source' => $original->exchange_rate_source,
                'exchange_rate_date' => $original->exchange_rate_date,
                'tax_total_tax_currency' => $original->tax_total_tax_currency === null ? null : -$original->tax_total_tax_currency,
                'buyer_name' => $original->buyer_name,
                'buyer_tax_number' => $original->buyer_tax_number,
                'buyer_country_code' => $original->buyer_country_code,
                'buyer_postal_code' => $original->buyer_postal_code,
                'buyer_city' => $original->buyer_city,
                'buyer_state' => $original->buyer_state,
                'buyer_address_line' => $original->buyer_address_line,
                'buyer_street' => $original->buyer_street,
                'buyer_house_number' => $original->buyer_house_number,
                'buyer_email' => $original->buyer_email,
                'buyer_eu_vat_number' => $original->buyer_eu_vat_number,
                'buyer_taxpayer_status' => $original->buyer_taxpayer_status,
                'currency_code' => $original->currency_code,
                'net_total' => -$original->net_total,
                'vat_total' => -$original->vat_total,
                'gross_total' => -$original->gross_total,
                'note' => null,
                'actor_id' => $actorId,
            ]);

            foreach ($original->lines as $line) {
                InvoiceLine::query()->create([
                    'invoice_id' => $storno->id,
                    'description' => $line->description,
                    'quantity' => $line->quantity,
                    'unit_price_net' => $line->unit_price_net,
                    'vat_rate_basis_points' => $line->vat_rate_basis_points,
                    'unit' => $line->unit,
                    'vat_rate_code' => $line->vat_rate_code,
                    'vat_treatment' => $line->vat_treatment,
                    'net_total' => -$line->net_total,
                    'vat_total' => -$line->vat_total,
                    'gross_total' => -$line->gross_total,
                ]);
            }

            $connection->afterCommit(static fn () => event(new InvoiceDrafted(
                tenantId: $storno->tenant_id,
                invoiceId: $storno->id,
                buyerName: $storno->buyer_name,
                currencyCode: $storno->currency_code,
                netTotal: $storno->net_total,
                vatTotal: $storno->vat_total,
                grossTotal: $storno->gross_total,
                actorId: $actorId,
                occurredAt: $storno->created_at->toImmutable(),
            )));

            return $storno;
        });

        return $storno->load('lines')->toData();
    }

    /**
     * @param  array{buyer_name: string, buyer_tax_number?: string|null, buyer_country_code: string, buyer_postal_code?: string|null, buyer_city?: string|null, buyer_state?: string|null, buyer_address_line?: string|null, buyer_street?: string|null, buyer_house_number?: string|null, buyer_email?: string|null, buyer_eu_vat_number?: string|null, buyer_taxpayer_status?: string|null}  $buyer
     * @param  list<array{description: string, quantity: string, unit_price: string, vat_rate_bp: int, unit?: string|null, vat_rate_code?: string|null}>  $lines
     * @param  array<string, mixed>  $documentTerms
     */
    public function update(Invoice $invoice, array $buyer, array $lines, ?string $note, ?int $actorId, array $documentTerms = []): InvoiceData
    {
        $rateDate = CarbonImmutable::parse($documentTerms['invoice_date'] ?? $invoice->invoice_date ?? $this->today());
        $corrective = $invoice->original_invoice_id !== null;
        $currency = $corrective ? $invoice->currency_code : $this->requestedCurrency($documentTerms);
        $exchange = $corrective ? [] : $this->exchangeAttributes($currency, [...$documentTerms, 'fulfillment_date' => $documentTerms['fulfillment_date'] ?? $invoice->fulfillment_date?->toDateString()]);
        $prepared = $this->prepareLines($lines, $currency, $buyer['buyer_country_code'], $rateDate);
        $totals = $this->totals($prepared, $currency);
        $connection = DB::connection();

        $updated = $connection->transaction(function () use ($connection, $invoice, $buyer, $prepared, $totals, $currency, $exchange, $note, $actorId, $documentTerms): Invoice {
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);

            if ($invoice->status !== InvoiceStatus::Draft) {
                throw InvalidInvoice::alreadyIssued();
            }

            if ($invoice->invoice_type === InvoiceType::Storno) {
                throw InvalidInvoice::alreadyIssued();
            }

            $invoice->fill([
                ...$this->buyerAttributes($buyer),
                'currency_code' => $currency,
                'net_total' => $totals['net']->minorAmount(),
                'vat_total' => $totals['vat']->minorAmount(),
                'gross_total' => $totals['gross']->minorAmount(),
                'note' => $note,
                ...$this->documentTermAttributes($documentTerms, $invoice),
                ...$exchange,
            ]);
            $invoice->save();

            $invoice->lines()->delete();
            $this->writeLines($invoice, $prepared);
            $this->storeTaxCurrencyTotal($invoice);

            $connection->afterCommit(static fn () => event(new InvoiceUpdated(
                tenantId: $invoice->tenant_id,
                invoiceId: $invoice->id,
                buyerName: $invoice->buyer_name,
                currencyCode: $invoice->currency_code,
                netTotal: $invoice->net_total,
                vatTotal: $invoice->vat_total,
                grossTotal: $invoice->gross_total,
                actorId: $actorId,
                occurredAt: now()->toImmutable(),
            )));

            return $invoice;
        });

        return $updated->load('lines')->toData();
    }

    public function delete(Invoice $invoice, ?int $actorId): void
    {
        $connection = DB::connection();

        $connection->transaction(function () use ($connection, $invoice, $actorId): void {
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);

            if ($invoice->status !== InvoiceStatus::Draft) {
                throw InvalidInvoice::alreadyIssued();
            }

            $occurredAt = now()->toImmutable();
            $event = new InvoiceDeleted(
                tenantId: $invoice->tenant_id,
                invoiceId: $invoice->id,
                buyerName: $invoice->buyer_name,
                actorId: $actorId,
                occurredAt: $occurredAt,
            );

            $invoice->delete();

            $connection->afterCommit(static fn () => event($event));
        });
    }

    /**
     * @param  array{buyer_name: string, buyer_tax_number?: string|null, buyer_country_code: string, buyer_postal_code?: string|null, buyer_city?: string|null, buyer_state?: string|null, buyer_address_line?: string|null, buyer_street?: string|null, buyer_house_number?: string|null, buyer_email?: string|null, buyer_eu_vat_number?: string|null, buyer_taxpayer_status?: string|null}  $buyer
     * @return array<string, string|null>
     */
    private function buyerAttributes(array $buyer): array
    {
        return [
            'buyer_name' => $buyer['buyer_name'],
            'buyer_tax_number' => $buyer['buyer_tax_number'] ?? null,
            'buyer_country_code' => $buyer['buyer_country_code'],
            'buyer_postal_code' => $buyer['buyer_postal_code'] ?? null,
            'buyer_city' => $buyer['buyer_city'] ?? null,
            'buyer_state' => $buyer['buyer_state'] ?? null,
            'buyer_address_line' => $buyer['buyer_address_line'] ?? null,
            'buyer_street' => $buyer['buyer_street'] ?? null,
            'buyer_house_number' => $buyer['buyer_house_number'] ?? null,
            'buyer_email' => $buyer['buyer_email'] ?? null,
            'buyer_eu_vat_number' => $buyer['buyer_eu_vat_number'] ?? null,
            'buyer_taxpayer_status' => $buyer['buyer_taxpayer_status'] ?? null,
        ];
    }

    /**
     * @param  list<array{description: string, quantity: string, unit_price: string, vat_rate_bp: int, unit?: string|null, vat_rate_code?: string|null}>  $lines
     * @return list<array{description: string, quantity: string, unit_price_net: Money, vat_rate_bp: int, unit: string|null, vat_rate_code: string|null, vat_treatment: string, net: Money, vat: Money, gross: Money}>
     */
    private function prepareLines(array $lines, string $currency, string $countryCode, CarbonImmutable $rateDate): array
    {
        if ($lines === []) {
            throw InvalidInvoice::emptyLines();
        }

        $prepared = [];

        foreach ($lines as $line) {
            $description = trim($line['description']);
            $quantity = str_replace(',', '.', trim($line['quantity']));

            if ($description === '' || preg_match('/^(?:0|[1-9]\d{0,8})(?:\.\d{1,3})?$/', $quantity) !== 1 || (float) $quantity <= 0) {
                throw InvalidInvoice::invalidLine();
            }

            $this->assertLineAmountInRange($line['unit_price'], $quantity);

            $unitNet = Money::ofMajor($line['unit_price'], $currency, RoundingRule::HalfUp);
            $net = $unitNet->multipliedBy($quantity, RoundingRule::HalfUp);
            $breakdown = $this->vat->fromNet($net, $line['vat_rate_bp']);
            $rate = isset($line['vat_rate_code']) ? $this->vatRates->find($countryCode, $line['vat_rate_code'], $rateDate) : null;

            $prepared[] = [
                'description' => mb_substr($description, 0, 255),
                'quantity' => $quantity,
                'unit_price_net' => $unitNet,
                'vat_rate_bp' => $line['vat_rate_bp'],
                'unit' => isset($line['unit']) && trim($line['unit']) !== '' ? mb_substr(trim($line['unit']), 0, 32) : null,
                'vat_rate_code' => isset($line['vat_rate_code']) && trim($line['vat_rate_code']) !== '' ? $line['vat_rate_code'] : null,
                'vat_treatment' => $rate?->treatment->value ?? VatTreatment::Unclassified->value,
                'net' => $breakdown->net,
                'vat' => $breakdown->vat,
                'gross' => $breakdown->gross,
            ];
        }

        return $this->allocateVatPerRate($prepared, $currency);
    }

    /**
     * @param  list<array{description: string, quantity: string, unit_price_net: Money, vat_rate_bp: int, unit: string|null, vat_rate_code: string|null, vat_treatment: string, net: Money, vat: Money, gross: Money}>  $prepared
     * @return list<array{description: string, quantity: string, unit_price_net: Money, vat_rate_bp: int, unit: string|null, vat_rate_code: string|null, vat_treatment: string, net: Money, vat: Money, gross: Money}>
     */
    private function allocateVatPerRate(array $prepared, string $currency): array
    {
        $groups = [];

        foreach ($prepared as $index => $line) {
            $groups[$line['vat_rate_bp'].'|'.($line['vat_rate_code'] ?? '')][] = $index;
        }

        $vatByLine = [];

        foreach ($groups as $indexes) {
            $rateBasisPoints = $prepared[$indexes[0]]['vat_rate_bp'];
            $net = Money::zero($currency);
            $weights = [];

            foreach ($indexes as $index) {
                $net = $net->plus($prepared[$index]['net']);
                $weights[] = $prepared[$index]['net']->amount * $rateBasisPoints;
            }

            if ($net->isNegative() || min($weights) < 0) {
                continue;
            }

            $rateVat = $this->vat->fromNet($net, $rateBasisPoints)->vat;
            $shares = array_sum($weights) > 0 ? $rateVat->allocate($weights) : array_fill(0, count($indexes), Money::zero($currency));

            foreach ($indexes as $position => $index) {
                $vatByLine[$index] = $shares[$position];
            }
        }

        $result = [];

        foreach ($prepared as $index => $line) {
            $vat = $vatByLine[$index] ?? $line['vat'];
            $result[] = [...$line, 'vat' => $vat, 'gross' => $line['net']->plus($vat)];
        }

        return $result;
    }

    /**
     * @param  list<array{description: string, quantity: string, unit_price_net: Money, vat_rate_bp: int, unit: string|null, vat_rate_code: string|null, vat_treatment: string, net: Money, vat: Money, gross: Money}>  $prepared
     * @return array{net: Money, vat: Money, gross: Money}
     */
    private function totals(array $prepared, string $currency): array
    {
        $net = Money::zero($currency);
        $vat = Money::zero($currency);
        $gross = Money::zero($currency);

        foreach ($prepared as $line) {
            $net = $net->plus($line['net']);
            $vat = $vat->plus($line['vat']);
            $gross = $gross->plus($line['gross']);
        }

        $limit = Money::ofMajor(self::MAX_INVOICE_GROSS_MAJOR, $currency, RoundingRule::HalfUp);

        if ($gross->greaterThan($limit)) {
            throw InvalidInvoice::amountOutOfRange();
        }

        return ['net' => $net, 'vat' => $vat, 'gross' => $gross];
    }

    private function assertLineAmountInRange(string $unitPrice, string $quantity): void
    {
        try {
            $lineNet = BigDecimal::of(str_replace(',', '.', trim($unitPrice)))->multipliedBy($quantity);
        } catch (MathException) {
            throw InvalidInvoice::invalidLine();
        }

        if ($lineNet->isGreaterThan(self::MAX_LINE_NET_MAJOR)) {
            throw InvalidInvoice::amountOutOfRange();
        }
    }

    /**
     * @param  list<array{description: string, quantity: string, unit_price_net: Money, vat_rate_bp: int, unit: string|null, vat_rate_code: string|null, vat_treatment: string, net: Money, vat: Money, gross: Money}>  $prepared
     */
    private function writeLines(Invoice $invoice, array $prepared): void
    {
        foreach ($prepared as $line) {
            InvoiceLine::query()->create([
                'invoice_id' => $invoice->id,
                'description' => $line['description'],
                'quantity' => $line['quantity'],
                'unit_price_net' => $line['unit_price_net']->minorAmount(),
                'vat_rate_basis_points' => $line['vat_rate_bp'],
                'unit' => $line['unit'],
                'vat_rate_code' => $line['vat_rate_code'],
                'vat_treatment' => $line['vat_treatment'],
                'net_total' => $line['net']->minorAmount(),
                'vat_total' => $line['vat']->minorAmount(),
                'gross_total' => $line['gross']->minorAmount(),
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $terms
     */
    private function requestedCurrency(array $terms): string
    {
        $tenantCurrency = $this->currencyCode();
        $requested = isset($terms['currency_code']) && is_string($terms['currency_code']) ? strtoupper(trim($terms['currency_code'])) : '';

        return $requested === '' ? $tenantCurrency : $requested;
    }

    /**
     * @param  array<string, mixed>  $terms
     * @return array<string, mixed>
     */
    private function exchangeAttributes(string $currency, array $terms): array
    {
        $none = ['exchange_rate' => null, 'exchange_rate_source' => null, 'exchange_rate_date' => null];
        $resolver = app()->bound(ExchangeRateResolver::class) ? app(ExchangeRateResolver::class) : null;
        $tenantId = (int) ($this->tenantContext->currentTenantId() ?? 0);

        $supported = $resolver !== null && $currency !== $resolver->taxCurrency() && $resolver->supports($tenantId, $currency);

        if (! $supported && $currency === $this->currencyCode()) {
            return $none;
        }

        if ($resolver === null || ! $supported) {
            throw InvalidInvoice::foreignCurrencyUnavailable();
        }

        $on = CarbonImmutable::parse($terms['fulfillment_date'] ?? $terms['invoice_date'] ?? $this->today());
        $manual = isset($terms['exchange_rate']) && is_string($terms['exchange_rate']) && $terms['exchange_rate'] !== ''
            ? new ManualExchangeRate(
                $terms['exchange_rate'],
                is_string($terms['exchange_rate_source'] ?? null) ? $terms['exchange_rate_source'] : '',
                CarbonImmutable::parse(is_string($terms['exchange_rate_date'] ?? null) ? $terms['exchange_rate_date'] : $on->toDateString()),
            )
            : null;

        try {
            $rate = $resolver->resolve($tenantId, $currency, $on, $manual);
        } catch (ExchangeRateUnavailable $unavailable) {
            throw InvalidInvoice::exchangeRateUnavailable($unavailable->reason);
        }

        return ['exchange_rate' => $rate->rate, 'exchange_rate_source' => $rate->source, 'exchange_rate_date' => $rate->date->toDateString()];
    }

    private function storeTaxCurrencyTotal(Invoice $invoice): void
    {
        $resolver = app()->bound(ExchangeRateResolver::class) ? app(ExchangeRateResolver::class) : null;
        $total = null;

        if ($invoice->exchange_rate !== null && $resolver !== null && $invoice->currency_code !== $resolver->taxCurrency()) {
            $lines = $invoice->load('lines')->toData()->lines;
            $total = (new TaxCurrencyConverter($invoice->currency_code, $resolver->taxCurrency(), $invoice->exchange_rate))->vatTotal(VatSummaryLine::group($lines));
        }

        $invoice->forceFill(['tax_total_tax_currency' => $total])->save();
    }

    private function currencyCode(): string
    {
        $tenantId = (int) ($this->tenantContext->currentTenantId() ?? 0);
        $tenant = $tenantId > 0 ? $this->tenants->find($tenantId) : null;

        if ($tenant === null) {
            throw InvalidInvoice::unknownTenant();
        }

        return $tenant->summary->currencyCode;
    }

    /**
     * @param  array<string, mixed>  $terms
     * @return array<string, mixed>
     */
    private function documentTermAttributes(array $terms, ?Invoice $original = null): array
    {
        $attributes = [];

        if (array_key_exists('invoice_date', $terms)) {
            $attributes['invoice_date'] = $terms['invoice_date'];
        }

        foreach (['fulfillment_date', 'due_date', 'payment_method', 'language_code', 'appearance', 'cash_accounting'] as $field) {
            if (array_key_exists($field, $terms)) {
                $attributes[$field] = $terms[$field];
            } elseif ($original !== null) {
                $attributes[$field] = $original->{$field};
            }
        }

        if ($original !== null) {
            foreach (['exchange_rate', 'exchange_rate_source', 'exchange_rate_date'] as $field) {
                $attributes[$field] = $original->{$field};
            }
        }

        return $attributes;
    }
}
