<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Purchasing;

use Carbon\CarbonImmutable;
use FountainTrade\Purchasing\Contracts\PurchaseReceiptSummary;
use FountainTrade\Purchasing\Contracts\PurchaseReportSource;
use FountainTrade\Purchasing\Models\Receipt;

final readonly class EloquentPurchaseReportSource implements PurchaseReportSource
{
    public function receiptsBetween(CarbonImmutable $from, CarbonImmutable $to): array
    {
        return array_values(Receipt::query()
            ->whereDoesntHave('reversal')
            ->select(['id', 'tenant_id', 'supplier_name', 'received_at', 'net_total', 'vat_total', 'gross_total', 'currency_code'])
            ->where('received_at', '>=', $this->storedBound($from))
            ->where('received_at', '<', $this->storedBound($to))
            ->orderBy('received_at')
            ->orderBy('id')
            ->get()
            ->map(static fn (Receipt $receipt): PurchaseReceiptSummary => new PurchaseReceiptSummary(
                $receipt->id,
                $receipt->supplier_name,
                $receipt->received_at->toImmutable(),
                $receipt->net_total,
                $receipt->vat_total,
                $receipt->gross_total,
                $receipt->currency_code,
            ))
            ->all());
    }

    private function storedBound(CarbonImmutable $bound): CarbonImmutable
    {
        return $bound->setTimezone((string) config('app.timezone'));
    }
}
