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
            self::field($exception->reason) => self::message($exception->reason),
        ]);
    }

    private static function field(string $reason): string
    {
        return match ($reason) {
            'unknown_supplier', 'inactive_supplier' => 'supplier_id',
            'unknown_location', 'inactive_location' => 'location_id',
            'unknown_product', 'inactive_product', 'empty_lines', 'invalid_line', 'amount_too_large' => 'lines',
            'order_not_editable', 'invalid_order_transition' => 'order',
            default => 'purchase',
        };
    }

    private static function message(string $reason): string
    {
        return match ($reason) {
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
            default => __('purchasing::purchasing.errors.unknown_tenant'),
        };
    }
}
