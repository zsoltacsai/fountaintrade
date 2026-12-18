<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Invoices;

use FountainTrade\Core\Contracts\Tenancy\TenantTimezone;
use FountainTrade\Invoicing\Contracts\InvoiceStatus;
use FountainTrade\Invoicing\Models\Invoice;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final readonly class RevertRejectedInvoice
{
    public function __construct(private TenantTimezone $timezones) {}

    public function revert(int $invoiceId, string $operationKey): ?Invoice
    {
        return DB::transaction(function () use ($invoiceId, $operationKey): ?Invoice {
            $invoice = Invoice::query()->with('lines')->lockForUpdate()->findOrFail($invoiceId);

            if (
                $invoice->status !== InvoiceStatus::Uncertain
                || $invoice->operation_key === null
                || ! hash_equals($invoice->operation_key, $operationKey)
                || $invoice->provider_invoice_id !== null
            ) {
                return null;
            }

            $derived = $invoice->original_invoice_id !== null;
            $today = Carbon::now($this->timezones->forTenant($invoice->tenant_id))->toDateString();
            $staleDate = $invoice->invoice_date !== null && $invoice->invoice_date->toDateString() < $today;

            $invoice->forceFill([
                'status' => InvoiceStatus::Draft,
                'operation_key' => null,
                'issue_attempted_at' => null,
                'issued_at' => null,
                'invoice_number' => null,
                'provider_message_code' => null,
                'provider_code' => $derived ? $invoice->provider_code : null,
                'seller_snapshot' => $derived ? $invoice->seller_snapshot : null,
                'invoice_date' => $staleDate ? $today : $invoice->invoice_date,
            ])->save();

            return $invoice;
        });
    }
}
