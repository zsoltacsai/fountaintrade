<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Http;

use FountainTrade\Core\Contracts\Money\Money;
use FountainTrade\Purchasing\Contracts\PurchaseReceiptData;
use FountainTrade\Purchasing\Contracts\PurchaseReceiptLineData;

final class ReceiptPresenter
{
    /**
     * @return array{id: int, order_id: int|null, supplier_id: int|null, supplier_name: string|null, location_id: int, currency: string, net_total: int, vat_total: int, gross_total: int, net_total_formatted: string, vat_total_formatted: string, gross_total_formatted: string, note: string|null, delivery_note_number: string|null, received_at: string, reversed_at: string|null, lines: list<array{id: int, product_id: int, order_line_id: int|null, description: string, quantity: string, unit_cost_net: int, unit_cost_net_formatted: string, vat_rate_bp: int, net_total: int, vat_total: int, gross_total: int, net_total_formatted: string, vat_total_formatted: string, gross_total_formatted: string}>}
     */
    public static function present(PurchaseReceiptData $receipt, string $locale): array
    {
        $money = static fn (int $amount): string => Money::ofMinor($amount, $receipt->currencyCode)->format($locale);

        return [
            'id' => $receipt->id,
            'order_id' => $receipt->orderId,
            'supplier_id' => $receipt->supplierId,
            'supplier_name' => $receipt->supplierName,
            'location_id' => $receipt->locationId,
            'currency' => $receipt->currencyCode,
            'net_total' => $receipt->netTotal,
            'vat_total' => $receipt->vatTotal,
            'gross_total' => $receipt->grossTotal,
            'net_total_formatted' => $money($receipt->netTotal),
            'vat_total_formatted' => $money($receipt->vatTotal),
            'gross_total_formatted' => $money($receipt->grossTotal),
            'note' => $receipt->note,
            'delivery_note_number' => $receipt->deliveryNoteNumber,
            'received_at' => $receipt->receivedAt->toIso8601String(),
            'reversed_at' => $receipt->reversedAt?->toIso8601String(),
            'lines' => array_map(static fn (PurchaseReceiptLineData $line): array => [
                'id' => $line->id,
                'product_id' => $line->productId,
                'order_line_id' => $line->orderLineId,
                'description' => $line->description,
                'quantity' => $line->quantity,
                'unit_cost_net' => $line->unitCostNet,
                'unit_cost_net_formatted' => $money($line->unitCostNet),
                'vat_rate_bp' => $line->vatRateBasisPoints,
                'net_total' => $line->netTotal,
                'vat_total' => $line->vatTotal,
                'gross_total' => $line->grossTotal,
                'net_total_formatted' => $money($line->netTotal),
                'vat_total_formatted' => $money($line->vatTotal),
                'gross_total_formatted' => $money($line->grossTotal),
            ], $receipt->lines),
        ];
    }
}
