<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Invoices;

use FountainTrade\Invoicing\Contracts\InvalidInvoice;
use FountainTrade\Invoicing\Contracts\InvoiceData;
use FountainTrade\Invoicing\Contracts\InvoiceStatus;
use FountainTrade\Invoicing\Events\InvoiceIssued;
use FountainTrade\Invoicing\Models\Invoice;
use FountainTrade\Invoicing\Models\InvoiceNumberSeries;
use Illuminate\Support\Facades\DB;

final readonly class IssueInvoice
{
    public function issue(Invoice $invoice, string $operationKey, ?int $actorId): InvoiceData
    {
        if (preg_match('/^[A-Za-z0-9._:-]{16,128}$/', $operationKey) !== 1) {
            throw InvalidInvoice::operationKeyConflict();
        }

        $issued = DB::transaction(function () use ($invoice, $operationKey, $actorId): Invoice {
            $current = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);
            $existingOperation = Invoice::query()->where('operation_key', $operationKey)->first();

            if ($existingOperation !== null) {
                if ($existingOperation->id !== $current->id) {
                    throw InvalidInvoice::operationKeyConflict();
                }

                return $existingOperation->load('lines');
            }

            if ($current->status !== InvoiceStatus::Draft) {
                if ($current->status === InvoiceStatus::Issued) {
                    return $current->load('lines');
                }

                throw InvalidInvoice::alreadyIssued();
            }

            if ($current->original_invoice_id !== null) {
                $original = Invoice::query()->find($current->original_invoice_id);

                if ($original === null || $original->status !== InvoiceStatus::Issued) {
                    throw InvalidInvoice::originalNotIssued();
                }
            }

            $issuedAt = now()->toImmutable();
            $year = (int) $issuedAt->format('Y');
            $series = InvoiceNumberSeries::query()->firstOrCreate(
                ['series_year' => $year],
                ['prefix' => sprintf('FT-%d-%d', $current->tenant_id, $year), 'last_number' => 0],
            );
            $series = InvoiceNumberSeries::query()->lockForUpdate()->findOrFail($series->id);
            $nextNumber = $series->last_number + 1;
            $series->forceFill(['last_number' => $nextNumber])->save();

            $current->forceFill([
                'status' => InvoiceStatus::Issued,
                'invoice_type' => $current->invoice_type ?? 'normal',
                'invoice_number' => sprintf('%s-%06d', $series->prefix, $nextNumber),
                'issued_at' => $issuedAt,
                'operation_key' => $operationKey,
                'actor_id' => $actorId,
            ])->save();

            $event = new InvoiceIssued(
                tenantId: $current->tenant_id,
                invoiceId: $current->id,
                invoiceNumber: $current->invoice_number,
                buyerName: $current->buyer_name,
                currencyCode: $current->currency_code,
                netTotal: $current->net_total,
                vatTotal: $current->vat_total,
                grossTotal: $current->gross_total,
                actorId: $actorId,
                occurredAt: $issuedAt,
            );

            DB::afterCommit(static fn () => event($event));

            return $current->load('lines');
        }, attempts: 3);

        return $issued->toData();
    }
}
