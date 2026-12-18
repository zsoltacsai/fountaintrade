<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Invoices;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantTimezone;
use FountainTrade\Invoicing\Contracts\InvalidInvoice;
use FountainTrade\Invoicing\Contracts\InvoiceProviderResult;
use FountainTrade\Invoicing\Contracts\InvoiceStatus;
use FountainTrade\Invoicing\Models\Invoice;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final readonly class ResolveUncertainInvoice
{
    public function __construct(
        private ManagesTenantContext $context,
        private RecordInvoiceProviderResult $results,
        private AuditLog $audit,
        private ReconcileInvoiceProviderOperation $reconciliation,
        private TenantTimezone $timezones,
    ) {}

    public function revertToDraft(int $invoiceId, string $operator, string $reason): Invoice
    {
        $tenantId = $this->tenantOf($invoiceId);

        return $this->context->runAs($tenantId, function () use ($invoiceId, $operator, $reason, $tenantId): Invoice {
            $current = Invoice::query()->findOrFail($invoiceId);
            $this->assertUncertain($current);

            $reconciled = $current;

            if ($current->provider_code !== null) {
                try {
                    $reconciled = $this->reconciliation->reconcile($current);
                } catch (InvalidInvoice $unreachable) {
                    if ($unreachable->reason !== 'provider_unavailable') {
                        throw $unreachable;
                    }
                }
            }

            if ($reconciled->status === InvoiceStatus::Issued) {
                throw InvalidInvoice::alreadyIssued();
            }

            if ($reconciled->status === InvoiceStatus::Draft) {
                return $reconciled->load('lines');
            }

            return DB::transaction(function () use ($invoiceId, $operator, $reason, $tenantId): Invoice {
                $invoice = Invoice::query()->with('lines')->lockForUpdate()->findOrFail($invoiceId);
                $this->assertUncertain($invoice);

                $previous = ['provider_invoice_id' => $invoice->provider_invoice_id, 'message_code' => $invoice->provider_message_code];
                $derived = $invoice->original_invoice_id !== null;
                $today = Carbon::now($this->timezones->forTenant($tenantId))->toDateString();
                $staleDate = $invoice->invoice_date !== null && $invoice->invoice_date->toDateString() < $today;

                $invoice->forceFill([
                    'status' => InvoiceStatus::Draft,
                    'operation_key' => null,
                    'issue_attempted_at' => null,
                    'issued_at' => null,
                    'invoice_number' => null,
                    'provider_invoice_id' => null,
                    'provider_message_code' => null,
                    'provider_code' => $derived ? $invoice->provider_code : null,
                    'seller_snapshot' => $derived ? $invoice->seller_snapshot : null,
                    'invoice_date' => $staleDate ? $today : $invoice->invoice_date,
                ])->save();

                $this->record('invoicing.invoice.uncertain_reverted', $tenantId, $invoiceId, $operator, $reason, $previous);

                return $invoice;
            });
        });
    }

    public function confirmIssued(int $invoiceId, string $providerInvoiceId, string $invoiceNumber, CarbonImmutable $invoiceDate, string $operator, string $reason): Invoice
    {
        $tenantId = $this->tenantOf($invoiceId);

        return $this->context->runAs($tenantId, function () use ($invoiceId, $providerInvoiceId, $invoiceNumber, $invoiceDate, $operator, $reason, $tenantId): Invoice {
            $invoice = Invoice::query()->findOrFail($invoiceId);
            $this->assertUncertain($invoice);
            $previous = ['provider_invoice_id' => $invoice->provider_invoice_id, 'message_code' => $invoice->provider_message_code];

            $outcome = $this->results->recordOutcome($invoiceId, (string) $invoice->operation_key, new InvoiceProviderResult(
                InvoiceStatus::Issued,
                $providerInvoiceId,
                $invoiceNumber,
                issuedAt: CarbonImmutable::now(),
                invoiceDate: $invoiceDate,
            ));

            $resolved = $outcome->invoice;

            if ($resolved->status !== InvoiceStatus::Issued || $resolved->provider_invoice_id !== $providerInvoiceId || $resolved->invoice_number !== $invoiceNumber) {
                throw InvalidInvoice::notUncertain();
            }

            if (! $outcome->becameIssued) {
                return $resolved;
            }

            $this->record('invoicing.invoice.uncertain_confirmed', $tenantId, $invoiceId, $operator, $reason, [...$previous, 'confirmed_provider_invoice_id' => $providerInvoiceId, 'confirmed_invoice_number' => $invoiceNumber]);

            return $resolved;
        });
    }

    private function tenantOf(int $invoiceId): int
    {
        $tenantId = Invoice::withoutTenantScope()->whereKey($invoiceId)->value('tenant_id');

        if (! is_int($tenantId)) {
            throw InvalidInvoice::unknownInvoice();
        }

        return $tenantId;
    }

    private function assertUncertain(Invoice $invoice): void
    {
        if ($invoice->status !== InvoiceStatus::Uncertain || $invoice->operation_key === null) {
            throw InvalidInvoice::notUncertain();
        }
    }

    /**
     * @param  array<string, string|null>  $previous
     */
    private function record(string $action, int $tenantId, int $invoiceId, string $operator, string $reason, array $previous): void
    {
        $this->audit->record(new AuditEntry(
            action: $action,
            tenantId: $tenantId,
            actorType: 'operator',
            subjectType: 'invoicing_invoice',
            subjectId: $invoiceId,
            context: [...$previous, 'operator' => mb_substr($operator, 0, 120), 'reason' => mb_substr($reason, 0, 255)],
        ));
    }
}
