<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Contracts;

use RuntimeException;

final class InvalidSaleReturn extends RuntimeException
{
    private function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }

    public static function unknownSale(): self
    {
        return new self('unknown_sale');
    }

    public static function emptyLines(): self
    {
        return new self('empty_lines');
    }

    public static function unknownSaleLine(): self
    {
        return new self('unknown_sale_line');
    }

    public static function duplicateSaleLine(): self
    {
        return new self('duplicate_sale_line');
    }

    public static function invalidQuantity(): self
    {
        return new self('invalid_quantity');
    }

    public static function quantityExceedsRemaining(): self
    {
        return new self('quantity_exceeds_remaining');
    }

    public static function alreadyFullyReturned(): self
    {
        return new self('already_fully_returned');
    }

    public static function dayClosed(): self
    {
        return new self('day_closed');
    }

    public static function stockRejected(): self
    {
        return new self('stock_rejected');
    }
}
