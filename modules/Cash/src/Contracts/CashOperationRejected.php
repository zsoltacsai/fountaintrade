<?php

declare(strict_types=1);

namespace FountainTrade\Cash\Contracts;

use RuntimeException;

final class CashOperationRejected extends RuntimeException
{
    private function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }

    public static function unknownRegister(): self
    {
        return new self('unknown_register');
    }

    public static function unknownLocation(): self
    {
        return new self('unknown_location');
    }

    public static function registerExists(): self
    {
        return new self('register_exists');
    }

    public static function invalidCurrency(): self
    {
        return new self('invalid_currency');
    }

    public static function sessionAlreadyOpen(): self
    {
        return new self('session_already_open');
    }

    public static function noOpenSession(): self
    {
        return new self('no_open_session');
    }

    public static function sessionClosed(): self
    {
        return new self('session_closed');
    }

    public static function unknownSession(): self
    {
        return new self('unknown_session');
    }

    public static function invalidAmount(): self
    {
        return new self('invalid_amount');
    }

    public static function negativeCash(): self
    {
        return new self('negative_cash');
    }

    public static function insufficientCash(): self
    {
        return new self('insufficient_cash');
    }

    public static function moduleUnavailable(): self
    {
        return new self('module_unavailable');
    }

    public static function duplicateReference(): self
    {
        return new self('duplicate_reference');
    }

    public static function referenceRequired(): self
    {
        return new self('reference_required');
    }

    public static function justificationRequired(): self
    {
        return new self('justification_required');
    }

    public static function amountTooLarge(): self
    {
        return new self('amount_too_large');
    }

    public static function duplicateOperation(): self
    {
        return new self('duplicate_operation');
    }
}
