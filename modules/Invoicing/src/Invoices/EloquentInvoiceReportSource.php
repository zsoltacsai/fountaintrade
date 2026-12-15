<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Invoices;

use Carbon\CarbonImmutable;
use FountainTrade\Invoicing\Contracts\InvoiceReportSource;
use FountainTrade\Invoicing\Contracts\InvoiceTotals;
use FountainTrade\Invoicing\Models\Invoice;

final readonly class EloquentInvoiceReportSource implements InvoiceReportSource
{
    public function totalsBetween(CarbonImmutable $from, CarbonImmutable $to): InvoiceTotals
    {
        $row = Invoice::query()
            ->whereBetween('created_at', [$from->startOfDay(), $to->endOfDay()])
            ->toBase()
            ->selectRaw('COUNT(*) AS invoice_count')
            ->selectRaw('COALESCE(SUM(COALESCE(net_minor, net_total)), 0) AS net_total')
            ->selectRaw('COALESCE(SUM(COALESCE(vat_minor, vat_total)), 0) AS vat_total')
            ->selectRaw('COALESCE(SUM(COALESCE(gross_minor, gross_total)), 0) AS gross_total')
            ->first();

        return new InvoiceTotals(
            (int) ($row->invoice_count ?? 0),
            (int) ($row->net_total ?? 0),
            (int) ($row->vat_total ?? 0),
            (int) ($row->gross_total ?? 0),
        );
    }
}
