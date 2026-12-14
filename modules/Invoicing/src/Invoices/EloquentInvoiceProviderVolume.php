<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Invoices;

use Carbon\CarbonImmutable;
use FountainTrade\Invoicing\Contracts\InvoiceProviderVolume;
use FountainTrade\Invoicing\Contracts\InvoiceStatus;
use FountainTrade\Invoicing\Contracts\InvoiceType;
use FountainTrade\Invoicing\Models\Invoice;

final class EloquentInvoiceProviderVolume implements InvoiceProviderVolume
{
    public function issuedCount(string $providerCode, CarbonImmutable $from, CarbonImmutable $to): int
    {
        return Invoice::query()
            ->where('provider_code', $providerCode)
            ->where('invoice_type', InvoiceType::Normal->value)
            ->whereIn('status', [InvoiceStatus::Issued->value, InvoiceStatus::Uncertain->value])
            ->where('issue_attempted_at', '>=', $from)
            ->where('issue_attempted_at', '<', $to)
            ->count();
    }
}
