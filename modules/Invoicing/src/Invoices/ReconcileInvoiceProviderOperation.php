<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Invoices;

use FountainTrade\Invoicing\Contracts\InvalidInvoice;
use FountainTrade\Invoicing\Contracts\InvoiceProviderRegistry;
use FountainTrade\Invoicing\Contracts\InvoiceProviderSettingsDirectory;
use FountainTrade\Invoicing\Contracts\InvoiceStatus;
use FountainTrade\Invoicing\Models\Invoice;

final readonly class ReconcileInvoiceProviderOperation
{
    public function __construct(
        private InvoiceProviderRegistry $providers,
        private InvoiceProviderSettingsDirectory $providerSettings,
        private RecordInvoiceProviderResult $results,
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
        } catch (\Throwable) {
            return $current;
        }

        return $this->results->record($current->id, $current->operation_key, $result);
    }
}
