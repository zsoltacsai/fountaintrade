<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Contracts;

use RuntimeException;

final class InvalidSale extends RuntimeException
{
    private function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }

    public static function emptyLines(): self
    {
        return new self('empty_lines');
    }

    public static function unknownTenant(): self
    {
        return new self('unknown_tenant');
    }

    public static function unknownLocation(): self
    {
        return new self('unknown_location');
    }

    public static function inactiveLocation(): self
    {
        return new self('inactive_location');
    }

    public static function unknownCustomer(): self
    {
        return new self('unknown_customer');
    }

    public static function unknownProduct(string $sku): self
    {
        return new self('unknown_product');
    }

    public static function inactiveProduct(string $sku): self
    {
        return new self('inactive_product');
    }

    public static function invalidLine(): self
    {
        return new self('invalid_line');
    }

    public static function cashShort(): self
    {
        return new self('cash_short');
    }

    public static function priceMismatch(): self
    {
        return new self('price_mismatch');
    }

    public static function manualPriceForbidden(): self
    {
        return new self('manual_price_forbidden');
    }

    public static function cashSessionRequired(): self
    {
        return new self('cash_session_required');
    }

    public static function amountOutOfRange(): self
    {
        return new self('amount_out_of_range');
    }

    public static function dayClosed(): self
    {
        return new self('day_closed');
    }
}
