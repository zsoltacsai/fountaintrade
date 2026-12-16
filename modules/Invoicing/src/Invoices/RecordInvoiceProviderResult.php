<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Invoices;

use FountainTrade\Invoicing\Contracts\InvoiceProviderResult;
use FountainTrade\Invoicing\Contracts\InvoiceStatus;
use FountainTrade\Invoicing\Events\InvoiceIssued;
use FountainTrade\Invoicing\Jobs\ArchiveInvoicePdf;
use FountainTrade\Invoicing\Models\Invoice;
use Illuminate\Support\Facades\DB;

final readonly class RecordInvoiceProviderResult
{
    public function __construct(private ProviderFailureLog $failures) {}

    public function record(int $invoiceId, string $operationKey, InvoiceProviderResult $result): Invoice
    {
        return $this->recordOutcome($invoiceId, $operationKey, $result)->invoice;
    }

    public function recordOutcome(int $invoiceId, string $operationKey, InvoiceProviderResult $result): RecordedProviderResult
    {
        [$updated, $becameIssued] = DB::transaction(function () use ($invoiceId, $operationKey, $result): array {
            $invoice = Invoice::query()->with('lines')->lockForUpdate()->findOrFail($invoiceId);

            if ($invoice->status === InvoiceStatus::Draft && $this->confirmsExistingDocument($result)) {
                $this->failures->recordLateConfirmation($invoice, $result);

                return [$invoice, false];
            }

            if ($invoice->status !== InvoiceStatus::Uncertain || ! hash_equals((string) $invoice->operation_key, $operationKey)) {
                return [$invoice, false];
            }

            $issued = $result->status === InvoiceStatus::Issued
                && $result->invoiceNumber !== null
                && $result->providerInvoiceId !== null;

            $invoice->forceFill([
                'status' => $issued ? InvoiceStatus::Issued : InvoiceStatus::Uncertain,
                'invoice_number' => $issued ? $result->invoiceNumber : null,
                'provider_invoice_id' => $result->providerInvoiceId,
                'provider_message_code' => $issued ? null : $result->messageCode,
                'issued_at' => $issued ? ($result->issuedAt ?? now()->toImmutable()) : null,
                'invoice_date' => $issued && $result->invoiceDate !== null
                    ? $result->invoiceDate->toDateString()
                    : $invoice->invoice_date,
            ])->save();

            if (! $issued) {
                $this->failures->recordUncertainResult($invoice, $result);
            }

            return [$invoice, $issued];
        });

        if (! $becameIssued || $updated->invoice_number === null) {
            return new RecordedProviderResult($updated, false);
        }

        event(new InvoiceIssued(
            tenantId: $updated->tenant_id,
            invoiceId: $updated->id,
            invoiceNumber: $updated->invoice_number,
            buyerName: $updated->buyer_name,
            currencyCode: $updated->currency_code,
            netTotal: $updated->net_total,
            vatTotal: $updated->vat_total,
            grossTotal: $updated->gross_total,
            actorId: $updated->actor_id,
            occurredAt: $updated->issued_at->toImmutable(),
        ));

        if ($updated->provider_code !== null && $updated->provider_invoice_id !== null) {
            ArchiveInvoicePdf::dispatch($updated->tenant_id, $updated->id)->afterCommit();
            $updated->refresh();
        }

        return new RecordedProviderResult($updated, true);
    }

    private function confirmsExistingDocument(InvoiceProviderResult $result): bool
    {
        return $result->status === InvoiceStatus::Issued
            && $result->invoiceNumber !== null
            && $result->providerInvoiceId !== null;
    }
}
