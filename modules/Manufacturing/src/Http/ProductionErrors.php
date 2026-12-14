<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Http;

use FountainTrade\Catalog\Contracts\ProductCatalog;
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

    private static function shortages(InvalidProduction $exception): string
    {
        $ids = array_values(array_filter(array_map('intval', array_keys($exception->context))));
        $products = $ids === [] ? [] : app(ProductCatalog::class)->findMany($ids);
        $parts = [];

        foreach ($exception->context as $product => $line) {
            $label = isset($products[(int) $product]) ? $products[(int) $product]->sku : __('manufacturing::errors.unknown_component');
            $figures = preg_match('/^\d+\.\d{3}\/\d+\.\d{3}$/', (string) $line) === 1 ? (string) $line : __('manufacturing::errors.insufficient_stock');
            $parts[] = $label.': '.$figures;
        }

        return implode(', ', $parts);
    }

    private static function field(string $reason): string
    {
        return match ($reason) {
            'unknown_product', 'inactive_product', 'invalid_line', 'duplicate_component', 'self_component', 'empty_bom', 'bom_cycle', 'bom_too_deep', 'substitute_unit_mismatch', 'bom_graph_too_large' => 'lines',
            'invalid_quantity', 'amount_too_large' => 'quantity',
            'invalid_validity', 'validity_overlap' => 'valid_from',
            'invalid_due_date' => 'due_on',
            'unknown_location', 'inactive_location' => 'location_id',
            'close_reason_required' => 'reason',
            'over_completion', 'invalid_completion' => 'good_quantity',
            'invalid_operation_key', 'operation_key_reused' => 'operation_key',
            'insufficient_components' => 'components',
            'invalid_substitute' => 'substitutions',
            'invalid_by_product' => 'by_products',
            'already_reversed', 'not_reversible' => 'completion',
            'invalid_period' => 'from',
            'invalid_operation' => 'operations',
            'invalid_quality_check' => 'inspected_quantity',
            'report_too_large' => 'report',
            'invalid_lot' => 'lot',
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
            'invalid_due_date' => __('manufacturing::errors.invalid_due_date'),
            'no_active_bom' => __('manufacturing::errors.no_active_bom'),
            'unknown_location' => __('manufacturing::errors.unknown_location'),
            'inactive_location' => __('manufacturing::errors.inactive_location'),
            'order_not_editable' => __('manufacturing::errors.order_not_editable'),
            'invalid_order_transition' => __('manufacturing::errors.invalid_order_transition'),
            'close_reason_required' => __('manufacturing::errors.close_reason_required'),
            'over_completion' => __('manufacturing::errors.over_completion'),
            'invalid_completion' => __('manufacturing::errors.invalid_completion'),
            'invalid_operation_key' => __('manufacturing::errors.invalid_operation_key'),
            'operation_key_reused' => __('manufacturing::errors.operation_key_reused'),
            'insufficient_components' => __('manufacturing::errors.insufficient_components', ['components' => self::shortages($exception)]),
            'invalid_substitute' => __('manufacturing::errors.invalid_substitute'),
            'invalid_by_product' => __('manufacturing::errors.invalid_by_product'),
            'already_reversed' => __('manufacturing::errors.already_reversed'),
            'not_reversible' => __('manufacturing::errors.not_reversible'),
            'invalid_period' => __('manufacturing::errors.invalid_period'),
            'invalid_operation' => __('manufacturing::errors.invalid_operation'),
            'invalid_quality_check' => __('manufacturing::errors.invalid_quality_check'),
            'report_too_large' => __('manufacturing::errors.report_too_large'),
            'invalid_lot' => __('manufacturing::errors.invalid_lot'),
            default => __('manufacturing::errors.generic'),
        };
    }
}
