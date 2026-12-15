<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Contracts;

use RuntimeException;

final class InvalidPurchase extends RuntimeException
{
    /**
     * @param  array<string, int|string|null>  $context
     */
    private function __construct(public readonly string $reason, public readonly array $context = [])
    {
        parent::__construct($reason);
    }

    public static function unknownTenant(): self
    {
        return new self('unknown_tenant');
    }

    public static function unknownSupplier(): self
    {
        return new self('unknown_supplier');
    }

    public static function unknownLocation(): self
    {
        return new self('unknown_location');
    }

    public static function inactiveLocation(): self
    {
        return new self('inactive_location');
    }

    public static function unknownProduct(string $sku): self
    {
        return new self('unknown_product');
    }

    public static function inactiveProduct(string $sku): self
    {
        return new self('inactive_product');
    }

    public static function emptyLines(): self
    {
        return new self('empty_lines');
    }

    public static function invalidLine(): self
    {
        return new self('invalid_line');
    }

    public static function inactiveSupplier(): self
    {
        return new self('inactive_supplier');
    }

    public static function orderNotEditable(): self
    {
        return new self('order_not_editable');
    }

    public static function invalidOrderTransition(): self
    {
        return new self('invalid_order_transition');
    }

    public static function amountTooLarge(): self
    {
        return new self('amount_too_large');
    }

    public static function overReceipt(): self
    {
        return new self('over_receipt');
    }

    public static function unknownOrderLine(): self
    {
        return new self('unknown_order_line');
    }

    public static function idempotencyConflict(): self
    {
        return new self('idempotency_conflict');
    }

    public static function closeReasonRequired(): self
    {
        return new self('close_reason_required');
    }

    public static function reversalReasonRequired(): self
    {
        return new self('reversal_reason_required');
    }

    public static function reversalStockRejected(): self
    {
        return new self('reversal_stock_rejected');
    }

    public static function supplierHasOpenOrders(): self
    {
        return new self('supplier_has_open_orders');
    }

    public static function deliveryNoteConflict(int $receiptId, ?string $supplierName, string $receivedOn): self
    {
        return new self('delivery_note_conflict', [
            'receipt_id' => $receiptId,
            'supplier_name' => $supplierName,
            'received_on' => $receivedOn,
        ]);
    }
}
