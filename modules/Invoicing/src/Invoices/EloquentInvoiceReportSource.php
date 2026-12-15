<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Invoices;

use Carbon\CarbonImmutable;
use FountainTrade\Invoicing\Contracts\InvoiceReportSource;
use FountainTrade\Invoicing\Contracts\InvoiceStatus;
use FountainTrade\Invoicing\Contracts\InvoiceTotals;
use FountainTrade\Invoicing\Contracts\InvoiceType;
use FountainTrade\Invoicing\Models\Invoice;

final readonly class EloquentInvoiceReportSource implements InvoiceReportSource
{
    public function totalsBetween(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $stornoType = InvoiceType::Storno->value;

        $rows = Invoice::query()
            ->where('status', InvoiceStatus::Issued->value)
            ->where('issued_at', '>=', $this->storedBound($from))
            ->where('issued_at', '<', $this->storedBound($to))
            ->toBase()
            ->select('currency_code')
            ->selectRaw('COALESCE(SUM(CASE WHEN invoice_type = ? THEN 0 ELSE 1 END), 0) AS invoice_count', [$stornoType])
            ->selectRaw('COALESCE(SUM(CASE WHEN invoice_type = ? THEN 0 ELSE COALESCE(net_minor, net_total) END), 0) AS net_total', [$stornoType])
            ->selectRaw('COALESCE(SUM(CASE WHEN invoice_type = ? THEN 0 ELSE COALESCE(vat_minor, vat_total) END), 0) AS vat_total', [$stornoType])
            ->selectRaw('COALESCE(SUM(CASE WHEN invoice_type = ? THEN 0 ELSE COALESCE(gross_minor, gross_total) END), 0) AS gross_total', [$stornoType])
            ->selectRaw('COALESCE(SUM(CASE WHEN invoice_type = ? THEN 1 ELSE 0 END), 0) AS storno_count', [$stornoType])
            ->selectRaw('COALESCE(SUM(CASE WHEN invoice_type = ? THEN COALESCE(net_minor, net_total) ELSE 0 END), 0) AS storno_net_total', [$stornoType])
            ->selectRaw('COALESCE(SUM(CASE WHEN invoice_type = ? THEN COALESCE(vat_minor, vat_total) ELSE 0 END), 0) AS storno_vat_total', [$stornoType])
            ->selectRaw('COALESCE(SUM(CASE WHEN invoice_type = ? THEN COALESCE(gross_minor, gross_total) ELSE 0 END), 0) AS storno_gross_total', [$stornoType])
            ->groupBy('currency_code')
            ->orderBy('currency_code')
            ->get();

        $totals = [];

        foreach ($rows as $row) {
            $totals[] = new InvoiceTotals(
                (string) $row->currency_code,
                (int) $row->invoice_count,
                (int) $row->net_total,
                (int) $row->vat_total,
                (int) $row->gross_total,
                (int) $row->storno_count,
                (int) $row->storno_net_total,
                (int) $row->storno_vat_total,
                (int) $row->storno_gross_total,
            );
        }

        return $totals;
    }

    private function storedBound(CarbonImmutable $bound): CarbonImmutable
    {
        return $bound->setTimezone((string) config('app.timezone'));
    }
}
