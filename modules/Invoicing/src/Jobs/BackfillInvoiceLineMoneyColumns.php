<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Jobs;

use App\Database\Backfill\Backfill;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class BackfillInvoiceLineMoneyColumns extends Backfill
{
    protected function table(): string
    {
        return 'invoicing_invoice_lines';
    }

    protected function pending(Builder $query): void
    {
        $query->whereNull('gross_minor')->whereNotNull('gross_total');
    }

    protected function copy(Builder $batch): int
    {
        return $batch->update([
            'unit_price_net_minor' => DB::raw('unit_price_net'),
            'net_minor' => DB::raw('net_total'),
            'vat_minor' => DB::raw('vat_total'),
            'gross_minor' => DB::raw('gross_total'),
        ]);
    }
}
