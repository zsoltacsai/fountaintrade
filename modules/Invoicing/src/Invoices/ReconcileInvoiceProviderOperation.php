<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Invoices;

use FountainTrade\Invoicing\Contracts\InvalidInvoice;
use FountainTrade\Invoicing\Contracts\InvoiceOperation;
use FountainTrade\Invoicing\Contracts\InvoiceProviderRegistry;
use FountainTrade\Invoicing\Contracts\InvoiceProviderRejected;
use FountainTrade\Invoicing\Contracts\InvoiceProviderSettingsDirectory;
use FountainTrade\Invoicing\Contracts\InvoiceStatus;
use FountainTrade\Invoicing\Contracts\InvoiceType;
use FountainTrade\Invoicing\Models\Invoice;

final readonly class ReconcileInvoiceProviderOperation
{
    public function __construct(
        private InvoiceProviderRegistry $providers,
        private InvoiceProviderSettingsDirectory $providerSettings,
        private RecordInvoiceProviderResult $results,
        private RevertRejectedInvoice $revertRejected,
        private ProviderFailureLog $failures,
    ) {}

    public function reconcile(Invoice $invoice): Invoice
    {
        $current = Invoice::query()->findOrFail($invoice->id);

        if ($current->status !== InvoiceStatus::Uncertain || $current->operation_key === null || $current->provider_code === null) {
            throw InvalidInvoice::notUncertain();
        }

        $provider = $this->providers->find($current->provider_code);
        $credentials = $this->providerSettings->credentialsFor($current->provider_code);

        if ($provider === null || $credentials === null) {
            throw InvalidInvoice::providerUnavailable();
        }

        try {
            $result = $provider->reconcile($current->load('lines')->toData(), $credentials, $current->operation_key);
        } catch (InvoiceProviderRejected $rejection) {
            if (! $this->graceElapsed($current)) {
                return $current;
            }

            $reverted = $this->revertRejected->revert($current->id, $current->operation_key);
            $this->failures->record($current, $this->operationOf($current), $rejection, $reverted !== null);

            return $reverted ?? Invoice::query()->findOrFail($current->id);
        } catch (\Throwable $failure) {
            $this->failures->record($current, $this->operationOf($current), $failure, false);

            return $current;
        }

        return $this->results->record($current->id, $current->operation_key, $result);
    }

    private function graceElapsed(Invoice $invoice): bool
    {
        $attemptedAt = $invoice->issue_attempted_at;

        return $attemptedAt === null
            || $attemptedAt->addSeconds((int) config('invoicing.rejection_grace_seconds', 900))->isPast();
    }

    private function operationOf(Invoice $invoice): InvoiceOperation
    {
        return match ($invoice->invoice_type) {
            InvoiceType::Modification => InvoiceOperation::Modification,
            InvoiceType::Storno => InvoiceOperation::Storno,
            default => InvoiceOperation::Issue,
        };
    }
}
