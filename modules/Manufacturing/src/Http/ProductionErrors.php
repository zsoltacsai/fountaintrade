<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Http;

use FountainTrade\Manufacturing\Contracts\InvalidProduction;
use Illuminate\Validation\ValidationException;

final class ProductionErrors
{
    public static function toValidation(InvalidProduction $exception): ValidationException
    {
        return ValidationException::withMessages([
            self::field($exception->reason) => self::message($exception),
        ]);
    }

    private static function field(string $reason): string
    {
        return match ($reason) {
            'unknown_product', 'inactive_product', 'invalid_line', 'duplicate_component', 'self_component', 'empty_bom', 'bom_cycle', 'bom_too_deep', 'substitute_unit_mismatch', 'bom_graph_too_large' => 'lines',
            'invalid_quantity', 'amount_too_large' => 'quantity',
            'invalid_validity', 'validity_overlap' => 'valid_from',
            default => 'bom',
        };
    }

    private static function message(InvalidProduction $exception): string
    {
        return match ($exception->reason) {
            'unknown_product' => __('manufacturing::errors.unknown_product'),
            'inactive_product' => __('manufacturing::errors.inactive_product'),
            'invalid_quantity' => __('manufacturing::errors.invalid_quantity'),
            'amount_too_large' => __('manufacturing::errors.amount_too_large'),
            'invalid_line' => __('manufacturing::errors.invalid_line'),
            'duplicate_component' => __('manufacturing::errors.duplicate_component'),
            'self_component' => __('manufacturing::errors.self_component'),
            'empty_bom' => __('manufacturing::errors.empty_bom'),
            'bom_not_editable' => __('manufacturing::errors.bom_not_editable'),
            'bom_cycle' => __('manufacturing::errors.bom_cycle'),
            'bom_too_deep' => __('manufacturing::errors.bom_too_deep'),
            'draft_exists' => __('manufacturing::errors.draft_exists'),
            'invalid_validity' => __('manufacturing::errors.invalid_validity'),
            'validity_overlap' => __('manufacturing::errors.validity_overlap'),
            'invalid_transition' => __('manufacturing::errors.invalid_transition'),
            'feature_disabled' => __('manufacturing::errors.feature_disabled'),
            'substitute_unit_mismatch' => __('manufacturing::errors.substitute_unit_mismatch', ['component' => (string) ($exception->context['component'] ?? ''), 'substitute' => (string) ($exception->context['substitute'] ?? '')]),
            'bom_graph_too_large' => __('manufacturing::errors.bom_graph_too_large'),
            default => __('manufacturing::errors.generic'),
        };
    }
}
