<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Invoices;

use Carbon\CarbonImmutable;
use FountainTrade\Invoicing\Contracts\InvoiceData;
use FountainTrade\Invoicing\Contracts\InvoiceDirectory;
use FountainTrade\Invoicing\Models\Invoice;

final readonly class EloquentInvoiceDirectory implements InvoiceDirectory
{
    public function find(int|string $id): ?InvoiceData
    {
        return Invoice::query()->with('lines')->find($id)?->toData();
    }

    public function recent(int $limit = 20): array
    {
        return array_values(Invoice::query()
            ->with('lines')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(max(1, min($limit, 100)))
            ->get()
            ->map(static fn (Invoice $invoice): InvoiceData => $invoice->toData())
            ->all());
    }

    public function between(CarbonImmutable $from, CarbonImmutable $to): array
    {
        return array_values(Invoice::query()
            ->with('lines')
            ->whereBetween('created_at', [$from->startOfDay(), $to->endOfDay()])
            ->orderBy('created_at')
            ->orderBy('id')
            ->get()
            ->map(static fn (Invoice $invoice): InvoiceData => $invoice->toData())
            ->all());
    }
}
