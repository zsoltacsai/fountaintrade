<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Invoices;

use FountainTrade\Invoicing\Contracts\InvoiceStatus;
use FountainTrade\Invoicing\Models\Invoice;
use Illuminate\Support\Facades\DB;

final readonly class RevertRejectedInvoice
{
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

            $invoice->forceFill([
                'status' => InvoiceStatus::Draft,
                'operation_key' => null,
                'issue_attempted_at' => null,
                'issued_at' => null,
                'invoice_number' => null,
                'provider_code' => $derived ? $invoice->provider_code : null,
                'seller_snapshot' => $derived ? $invoice->seller_snapshot : null,
            ])->save();

            return $invoice;
        });
    }
}
