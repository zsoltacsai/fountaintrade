<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Http;

use FountainTrade\Purchasing\Contracts\InvalidPurchase;
use Illuminate\Validation\ValidationException;

final class PurchaseErrors
{
    public static function toValidation(InvalidPurchase $exception): ValidationException
    {
        return ValidationException::withMessages([
            self::field($exception->reason) => self::message($exception),
        ]);
    }

    private static function field(string $reason): string
    {
        return match ($reason) {
            'unknown_supplier', 'inactive_supplier' => 'supplier_id',
            'unknown_location', 'inactive_location' => 'location_id',
            'unknown_product', 'inactive_product', 'empty_lines', 'invalid_line', 'amount_too_large', 'over_receipt', 'unknown_order_line' => 'lines',
            'order_not_editable', 'invalid_order_transition' => 'order',
            'idempotency_conflict' => 'idempotency_key',
            'close_reason_required', 'reversal_reason_required' => 'reason',
            'reversal_stock_rejected' => 'receipt',
            'supplier_has_open_orders' => 'supplier',
            'delivery_note_conflict' => 'delivery_note_conflict',
            default => 'purchase',
        };
    }

    private static function message(InvalidPurchase $exception): string
    {
        return match ($exception->reason) {
            'unknown_supplier' => __('purchasing::purchasing.errors.unknown_supplier'),
            'inactive_supplier' => __('purchasing::purchasing.errors.inactive_supplier'),
            'unknown_location' => __('purchasing::purchasing.errors.unknown_location'),
            'inactive_location' => __('purchasing::purchasing.errors.inactive_location'),
            'unknown_product' => __('purchasing::purchasing.errors.unknown_product'),
            'inactive_product' => __('purchasing::purchasing.errors.inactive_product'),
            'empty_lines' => __('purchasing::purchasing.errors.empty_lines'),
            'invalid_line' => __('purchasing::purchasing.errors.invalid_line'),
            'amount_too_large' => __('purchasing::purchasing.errors.amount_too_large'),
            'order_not_editable' => __('purchasing::purchasing.errors.order_not_editable'),
            'invalid_order_transition' => __('purchasing::purchasing.errors.invalid_order_transition'),
            'over_receipt' => __('purchasing::purchasing.errors.over_receipt'),
            'unknown_order_line' => __('purchasing::purchasing.errors.unknown_order_line'),
            'idempotency_conflict' => __('purchasing::purchasing.errors.idempotency_conflict'),
            'close_reason_required' => __('purchasing::purchasing.errors.close_reason_required'),
            'reversal_reason_required' => __('purchasing::purchasing.errors.reversal_reason_required'),
            'reversal_stock_rejected' => __('purchasing::purchasing.errors.reversal_stock_rejected'),
            'supplier_has_open_orders' => __('purchasing::purchasing.errors.supplier_has_open_orders'),
            'delivery_note_conflict' => __('purchasing::purchasing.errors.delivery_note_conflict', [
                'id' => $exception->context['receipt_id'] ?? '',
                'supplier' => $exception->context['supplier_name'] ?? '-',
                'date' => $exception->context['received_on'] ?? '',
            ]),
            default => __('purchasing::purchasing.errors.unknown_tenant'),
        };
    }
}
