<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Invoices;

use FountainTrade\Invoicing\Contracts\InvoiceOperation;
use FountainTrade\Invoicing\Contracts\InvoiceProviderRejected;
use FountainTrade\Invoicing\Contracts\InvoiceProviderResult;
use FountainTrade\Invoicing\Models\Invoice;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

final readonly class ProviderFailureLog
{
    public function record(Invoice $invoice, ?InvoiceOperation $operation, Throwable $failure, bool $revertedToDraft): string
    {
        $reference = Str::lower((string) Str::ulid());
        $rejection = $failure instanceof InvoiceProviderRejected ? $failure : null;

        Log::log($revertedToDraft ? 'warning' : 'error', 'invoicing.provider_operation_failed', [
            'error_reference' => $reference,
            'tenant_id' => $invoice->tenant_id,
            'invoice_id' => $invoice->id,
            'provider' => $invoice->provider_code,
            'operation' => $operation?->value,
            'outcome' => $revertedToDraft ? 'reverted_to_draft' : 'left_uncertain',
            'failure' => $failure::class,
            'reason' => $rejection?->reason,
            'http_status' => $rejection?->httpStatus,
            'details' => $rejection?->details,
        ]);

        return $reference;
    }

    public function recordLateConfirmation(Invoice $invoice, InvoiceProviderResult $result): string
    {
        $reference = Str::lower((string) Str::ulid());

        Log::error('invoicing.provider_confirmation_ignored', [
            'error_reference' => $reference,
            'tenant_id' => $invoice->tenant_id,
            'invoice_id' => $invoice->id,
            'provider' => $invoice->provider_code,
            'provider_invoice_id' => $result->providerInvoiceId,
            'invoice_number' => $result->invoiceNumber,
            'invoice_status' => $invoice->status->value,
        ]);

        return $reference;
    }

    public function recordUncertainResult(Invoice $invoice, InvoiceProviderResult $result): string
    {
        $reference = Str::lower((string) Str::ulid());

        Log::error('invoicing.provider_result_uncertain', [
            'error_reference' => $reference,
            'tenant_id' => $invoice->tenant_id,
            'invoice_id' => $invoice->id,
            'provider' => $invoice->provider_code,
            'provider_invoice_id' => $result->providerInvoiceId,
            'message_code' => $result->messageCode,
        ]);

        return $reference;
    }

    public function recordRejectionWithinGrace(Invoice $invoice, ?InvoiceOperation $operation, InvoiceProviderRejected $rejection): void
    {
        Log::info('invoicing.provider_rejection_within_grace', [
            'tenant_id' => $invoice->tenant_id,
            'invoice_id' => $invoice->id,
            'provider' => $invoice->provider_code,
            'operation' => $operation?->value,
            'reason' => $rejection->reason,
            'http_status' => $rejection->httpStatus,
        ]);
    }
}
