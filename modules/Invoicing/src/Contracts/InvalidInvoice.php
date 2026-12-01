<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts;

use RuntimeException;

final class InvalidInvoice extends RuntimeException
{
    private function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }

    public static function unknownTenant(): self
    {
        return new self('unknown_tenant');
    }

    public static function emptyLines(): self
    {
        return new self('empty_lines');
    }

    public static function invalidLine(): self
    {
        return new self('invalid_line');
    }

    public static function alreadyIssued(): self
    {
        return new self('already_issued');
    }

    public static function operationKeyConflict(): self
    {
        return new self('operation_key_conflict');
    }

    public static function originalNotIssued(): self
    {
        return new self('original_not_issued');
    }
}
