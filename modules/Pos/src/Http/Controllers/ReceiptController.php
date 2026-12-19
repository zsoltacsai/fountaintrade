<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Http\Controllers;

use FountainTrade\Core\Contracts\I18n\IntlFormatter;
use FountainTrade\Core\Contracts\Money\Money;
use FountainTrade\Core\Contracts\Tenancy\TenantTimezone;
use FountainTrade\Pos\Contracts\SaleLineData;
use FountainTrade\Pos\Contracts\SaleReturnData;
use FountainTrade\Pos\Receipts\ReceiptData;
use FountainTrade\Pos\Receipts\ReceiptService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final readonly class ReceiptController
{
    public function __construct(
        private ReceiptService $receipts,
        private IntlFormatter $intl,
        private TenantTimezone $timezones,
    ) {}

    public function print(Request $request, int $sale): InertiaResponse|JsonResponse
    {
        Gate::authorize('pos.sales.view');

        $receipt = $this->receipts->forSale($sale);

        if ($receipt === null) {
            abort(404);
        }

        return $this->respond($request, $receipt, isPublic: false);
    }

    public function show(Request $request, string $token): InertiaResponse|JsonResponse
    {
        $receipt = $this->receipts->byToken($token);

        if ($receipt === null) {
            abort(404);
        }

        return $this->respond($request, $receipt, isPublic: true);
    }

    private function respond(Request $request, ReceiptData $receipt, bool $isPublic): InertiaResponse|JsonResponse
    {
        $locale = app()->getLocale();
        $payload = $this->serialize($receipt, $locale);

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['receipt' => $payload]);
        }

        return Inertia::render('pos/Receipt', [
            'receipt' => $payload,
            'isPublic' => $isPublic,
            'documentKind' => $receipt->documentKind->value,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function serialize(ReceiptData $receipt, string $locale): array
    {
        $sale = $receipt->sale;
        $timezone = $this->timezones->forTenant($sale->tenantId);
        $money = static fn (int $amount): string => Money::ofMinor($amount, $sale->currencyCode)->format($locale);

        return [
            'sale_id' => $sale->id,
            'receipt_number' => $sale->receiptNumber,
            'completed_at' => $sale->completedAt->toIso8601String(),
            'completed_at_formatted' => $this->intl->formatDateTime($sale->completedAt, $locale, $timezone),
            'currency' => $sale->currencyCode,
            'payment_method' => $sale->paymentMethod->value,
            'payment_method_label' => $sale->paymentMethod->label(),
            'net_total' => $sale->netTotal,
            'vat_total' => $sale->vatTotal,
            'gross_total' => $sale->grossTotal,
            'rounding_total' => $sale->roundingTotal,
            'payable_total' => $sale->grossTotal + $sale->roundingTotal,
            'paid_total' => $sale->paidTotal,
            'change_total' => $sale->changeTotal,
            'net_total_formatted' => $money($sale->netTotal),
            'vat_total_formatted' => $money($sale->vatTotal),
            'gross_total_formatted' => $money($sale->grossTotal),
            'rounding_total_formatted' => $money($sale->roundingTotal),
            'payable_total_formatted' => $money($sale->grossTotal + $sale->roundingTotal),
            'paid_total_formatted' => $money($sale->paidTotal),
            'change_total_formatted' => $money($sale->changeTotal),
            'note' => $sale->note,
            'document_kind' => $receipt->documentKind->value,
            'receipt_token' => $receipt->receiptToken,
            'receipt_url' => $receipt->receiptUrl,
            'qr_data_uri' => $receipt->qrDataUri,
            'merchant' => $receipt->merchant,
            'location' => $receipt->location,
            'lines' => array_map(static fn (SaleLineData $line): array => [
                'id' => $line->id,
                'description' => $line->description,
                'quantity' => $line->quantity,
                'unit_price_net' => $line->unitPriceNet,
                'unit_price_net_formatted' => $money($line->unitPriceNet),
                'vat_rate_bp' => $line->vatRateBasisPoints,
                'vat_rate_code' => $line->vatRateCode,
                'vat_treatment' => $line->vatTreatment?->value,
                'net_total' => $line->netTotal,
                'vat_total' => $line->vatTotal,
                'gross_total' => $line->grossTotal,
                'net_total_formatted' => $money($line->netTotal),
                'vat_total_formatted' => $money($line->vatTotal),
                'gross_total_formatted' => $money($line->grossTotal),
            ], $sale->lines),
            'vat_breakdown' => array_map(static fn (array $row): array => [
                'vat_rate_bp' => $row['vat_rate_bp'],
                'net' => $row['net'],
                'vat' => $row['vat'],
                'gross' => $row['gross'],
                'net_formatted' => $money($row['net']),
                'vat_formatted' => $money($row['vat']),
                'gross_formatted' => $money($row['gross']),
            ], $receipt->vatBreakdown),
            'returns' => array_map(fn (SaleReturnData $return): array => [
                'id' => $return->id,
                'receipt_number' => $return->receiptNumber,
                'type' => $return->type->value,
                'type_label' => $return->type->label(),
                'refund_method_label' => $return->refundMethod->label(),
                'gross_total' => $return->grossTotal,
                'rounding_total' => $return->roundingTotal,
                'gross_total_formatted' => $money($return->grossTotal),
                'returned_at' => $return->returnedAt->toIso8601String(),
                'returned_at_formatted' => $this->intl->formatDateTime($return->returnedAt, $locale, $timezone),
                'reason' => $return->reason,
            ], $receipt->returns),
            'returned_net_total' => $receipt->returnedNetTotal,
            'returned_vat_total' => $receipt->returnedVatTotal,
            'returned_gross_total' => $receipt->returnedGrossTotal,
            'returned_gross_total_formatted' => $money($receipt->returnedGrossTotal),
            'effective_gross_total' => $sale->grossTotal - $receipt->returnedGrossTotal,
            'effective_gross_total_formatted' => $money($sale->grossTotal - $receipt->returnedGrossTotal),
        ];
    }
}
