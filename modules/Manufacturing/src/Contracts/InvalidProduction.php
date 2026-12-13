<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Contracts;

use RuntimeException;

final class InvalidProduction extends RuntimeException
{
    /**
     * @param  array<int|string, int|string|null>  $context
     */
    private function __construct(public readonly string $reason, public readonly array $context = [])
    {
        parent::__construct($reason);
    }

    public static function unknownProduct(string $reference): self
    {
        return new self('unknown_product', ['product' => $reference]);
    }

    public static function inactiveProduct(string $reference): self
    {
        return new self('inactive_product', ['product' => $reference]);
    }

    public static function invalidQuantity(string $value): self
    {
        return new self('invalid_quantity', ['value' => $value]);
    }

    public static function amountTooLarge(): self
    {
        return new self('amount_too_large');
    }

    public static function invalidLine(): self
    {
        return new self('invalid_line');
    }

    public static function duplicateComponent(string $reference): self
    {
        return new self('duplicate_component', ['product' => $reference]);
    }

    public static function selfComponent(): self
    {
        return new self('self_component');
    }

    public static function emptyBom(): self
    {
        return new self('empty_bom');
    }

    public static function bomNotEditable(): self
    {
        return new self('bom_not_editable');
    }

    public static function bomCycle(): self
    {
        return new self('bom_cycle');
    }

    public static function bomTooDeep(): self
    {
        return new self('bom_too_deep');
    }

    public static function draftExists(): self
    {
        return new self('draft_exists');
    }

    public static function invalidValidity(): self
    {
        return new self('invalid_validity');
    }

    public static function validityOverlap(): self
    {
        return new self('validity_overlap');
    }

    public static function invalidSubstitute(): self
    {
        return new self('invalid_substitute');
    }

    public static function invalidByProduct(): self
    {
        return new self('invalid_by_product');
    }

    public static function alreadyReversed(): self
    {
        return new self('already_reversed');
    }

    public static function notReversible(): self
    {
        return new self('not_reversible');
    }

    public static function featureDisabled(): self
    {
        return new self('feature_disabled');
    }

    public static function substituteUnitMismatch(string $component, string $substitute): self
    {
        return new self('substitute_unit_mismatch', ['component' => $component, 'substitute' => $substitute]);
    }

    public static function bomGraphTooLarge(): self
    {
        return new self('bom_graph_too_large');
    }

    public static function invalidDueDate(): self
    {
        return new self('invalid_due_date');
    }

    public static function noActiveBom(): self
    {
        return new self('no_active_bom');
    }

    public static function unknownLocation(): self
    {
        return new self('unknown_location');
    }

    public static function inactiveLocation(): self
    {
        return new self('inactive_location');
    }

    public static function orderNotEditable(): self
    {
        return new self('order_not_editable');
    }

    public static function invalidOrderTransition(): self
    {
        return new self('invalid_order_transition');
    }

    public static function closeReasonRequired(): self
    {
        return new self('close_reason_required');
    }

    public static function overCompletion(): self
    {
        return new self('over_completion');
    }

    public static function invalidCompletion(): self
    {
        return new self('invalid_completion');
    }

    public static function invalidOperationKey(): self
    {
        return new self('invalid_operation_key');
    }

    public static function operationKeyReused(): self
    {
        return new self('operation_key_reused');
    }

    /**
     * @param  array<int|string, string>  $shortages
     */
    public static function insufficientComponents(array $shortages): self
    {
        return new self('insufficient_components', $shortages);
    }

    public static function invalidOperation(): self
    {
        return new self('invalid_operation');
    }

    public static function invalidQualityCheck(): self
    {
        return new self('invalid_quality_check');
    }

    public static function invalidPeriod(): self
    {
        return new self('invalid_period');
    }

    public static function reportTooLarge(): self
    {
        return new self('report_too_large');
    }

    public static function invalidLot(): self
    {
        return new self('invalid_lot');
    }

    public static function invalidTransition(): self
    {
        return new self('invalid_transition');
    }
}
