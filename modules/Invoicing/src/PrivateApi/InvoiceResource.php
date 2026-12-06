<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\PrivateApi;

use FountainTrade\Invoicing\Contracts\InvoiceData;

final class InvoiceResource
{
    /**
     * @return array<string, mixed>
     */
    public static function from(InvoiceData $invoice, ?string $externalReference): array
    {
        return [
            'id' => $invoice->id,
            'status' => $invoice->status->value,
            'invoice_number' => $invoice->invoiceNumber,
            'invoice_type' => $invoice->type->value,
            'external_reference' => $externalReference,
            'currency' => $invoice->currencyCode,
            'net_total' => $invoice->netTotal,
            'vat_total' => $invoice->vatTotal,
            'gross_total' => $invoice->grossTotal,
            'issued_at' => $invoice->issuedAt?->toIso8601String(),
            'has_pdf' => $invoice->pdfPath !== null,
        ];
    }
}
