<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Invoices;

use FountainTrade\Invoicing\Contracts\InvoiceProviderRegistry;
use FountainTrade\Invoicing\Contracts\InvoiceProviderResult;
use FountainTrade\Invoicing\Contracts\InvoiceProviderSettingsDirectory;
use FountainTrade\Invoicing\Contracts\InvoiceStatus;
use FountainTrade\Invoicing\Events\InvoiceIssued;
use FountainTrade\Invoicing\Models\Invoice;
use Illuminate\Support\Facades\DB;

final readonly class RecordInvoiceProviderResult
{
    public function __construct(
        private InvoiceProviderRegistry $providers,
        private InvoiceProviderSettingsDirectory $providerSettings,
        private InvoicePdfArchive $pdfArchive,
    ) {}

    public function record(int $invoiceId, string $operationKey, InvoiceProviderResult $result): Invoice
    {
        [$updated, $becameIssued] = DB::transaction(function () use ($invoiceId, $operationKey, $result): array {
            $invoice = Invoice::query()->with('lines')->lockForUpdate()->findOrFail($invoiceId);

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
                'issued_at' => $issued ? ($result->issuedAt ?? now()->toImmutable()) : null,
            ])->save();

            return [$invoice, $issued];
        });

        if (! $becameIssued || $updated->invoice_number === null) {
            return $updated;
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

        $provider = $updated->provider_code === null ? null : $this->providers->find($updated->provider_code);
        $credentials = $updated->provider_code === null ? null : $this->providerSettings->credentialsFor($updated->provider_code);

        if ($provider !== null && $credentials !== null && $updated->provider_invoice_id !== null) {
            try {
                $pdf = $provider->fetchPdf($updated->provider_invoice_id, $credentials);

                if ($pdf !== null) {
                    $this->pdfArchive->store($updated, $pdf);
                }
            } catch (\Throwable) {
            }
        }

        return $updated;
    }
}
