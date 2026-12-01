<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Invoices;

use FountainTrade\Core\Contracts\Money\Money;
use FountainTrade\Core\Contracts\Money\RoundingRule;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantDirectory;
use FountainTrade\Core\Contracts\Vat\VatCalculator;
use FountainTrade\Invoicing\Contracts\InvalidInvoice;
use FountainTrade\Invoicing\Contracts\InvoiceData;
use FountainTrade\Invoicing\Contracts\InvoiceStatus;
use FountainTrade\Invoicing\Events\InvoiceDeleted;
use FountainTrade\Invoicing\Events\InvoiceDrafted;
use FountainTrade\Invoicing\Events\InvoiceUpdated;
use FountainTrade\Invoicing\Models\Invoice;
use FountainTrade\Invoicing\Models\InvoiceLine;
use Illuminate\Support\Facades\DB;

final readonly class DraftInvoices
{
    public function __construct(
        private TenantContext $tenantContext,
        private TenantDirectory $tenants,
        private VatCalculator $vat,
    ) {}

    /**
     * @param  array{buyer_name: string, buyer_tax_number?: string|null, buyer_country_code: string, buyer_postal_code?: string|null, buyer_city?: string|null, buyer_address_line?: string|null}  $buyer
     * @param  list<array{description: string, quantity: string, unit_price: string, vat_rate_bp: int}>  $lines
     */
    public function create(array $buyer, array $lines, ?string $note, ?int $actorId): InvoiceData
    {
        $currency = $this->currencyCode();
        $prepared = $this->prepareLines($lines, $currency);
        $totals = $this->totals($prepared, $currency);
        $connection = DB::connection();

        $invoice = $connection->transaction(function () use ($connection, $buyer, $prepared, $totals, $currency, $note, $actorId): Invoice {
            $invoice = Invoice::query()->create([
                ...$this->buyerAttributes($buyer),
                'status' => InvoiceStatus::Draft,
                'currency_code' => $currency,
                'net_total' => $totals['net']->minorAmount(),
                'vat_total' => $totals['vat']->minorAmount(),
                'gross_total' => $totals['gross']->minorAmount(),
                'note' => $note,
                'actor_id' => $actorId,
            ]);

            $this->writeLines($invoice, $prepared);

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

    /**
     * @param  array{buyer_name: string, buyer_tax_number?: string|null, buyer_country_code: string, buyer_postal_code?: string|null, buyer_city?: string|null, buyer_address_line?: string|null}  $buyer
     * @param  list<array{description: string, quantity: string, unit_price: string, vat_rate_bp: int}>  $lines
     */
    public function update(Invoice $invoice, array $buyer, array $lines, ?string $note, ?int $actorId): InvoiceData
    {
        $currency = $this->currencyCode();
        $prepared = $this->prepareLines($lines, $currency);
        $totals = $this->totals($prepared, $currency);
        $connection = DB::connection();

        $connection->transaction(function () use ($connection, $invoice, $buyer, $prepared, $totals, $currency, $note, $actorId): void {
            $invoice->fill([
                ...$this->buyerAttributes($buyer),
                'currency_code' => $currency,
                'net_total' => $totals['net']->minorAmount(),
                'vat_total' => $totals['vat']->minorAmount(),
                'gross_total' => $totals['gross']->minorAmount(),
                'note' => $note,
            ]);
            $invoice->save();

            $invoice->lines()->delete();
            $this->writeLines($invoice, $prepared);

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
        });

        return $invoice->load('lines')->toData();
    }

    public function delete(Invoice $invoice, ?int $actorId): void
    {
        $connection = DB::connection();

        $connection->transaction(function () use ($connection, $invoice, $actorId): void {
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
     * @param  array{buyer_name: string, buyer_tax_number?: string|null, buyer_country_code: string, buyer_postal_code?: string|null, buyer_city?: string|null, buyer_address_line?: string|null}  $buyer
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
            'buyer_address_line' => $buyer['buyer_address_line'] ?? null,
        ];
    }

    /**
     * @param  list<array{description: string, quantity: string, unit_price: string, vat_rate_bp: int}>  $lines
     * @return list<array{description: string, quantity: string, unit_price_net: Money, vat_rate_bp: int, net: Money, vat: Money, gross: Money}>
     */
    private function prepareLines(array $lines, string $currency): array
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

            $unitNet = Money::ofMajor($line['unit_price'], $currency, RoundingRule::HalfUp);
            $net = $unitNet->multipliedBy($quantity, RoundingRule::HalfUp);
            $breakdown = $this->vat->fromNet($net, $line['vat_rate_bp']);

            $prepared[] = [
                'description' => mb_substr($description, 0, 255),
                'quantity' => $quantity,
                'unit_price_net' => $unitNet,
                'vat_rate_bp' => $line['vat_rate_bp'],
                'net' => $breakdown->net,
                'vat' => $breakdown->vat,
                'gross' => $breakdown->gross,
            ];
        }

        return $prepared;
    }

    /**
     * @param  list<array{description: string, quantity: string, unit_price_net: Money, vat_rate_bp: int, net: Money, vat: Money, gross: Money}>  $prepared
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

        return ['net' => $net, 'vat' => $vat, 'gross' => $gross];
    }

    /**
     * @param  list<array{description: string, quantity: string, unit_price_net: Money, vat_rate_bp: int, net: Money, vat: Money, gross: Money}>  $prepared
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
                'net_total' => $line['net']->minorAmount(),
                'vat_total' => $line['vat']->minorAmount(),
                'gross_total' => $line['gross']->minorAmount(),
            ]);
        }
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
}
