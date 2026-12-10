<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts;

use RuntimeException;

final class InvoiceProviderRejected extends RuntimeException
{
    /** @param list<string> $details */
    private function __construct(
        public readonly string $reason,
        public readonly ?int $httpStatus,
        public readonly array $details,
    ) {
        parent::__construct('The invoice provider definitively rejected the operation.');
    }

    /** @param list<string> $details */
    public static function because(string $reason, ?int $httpStatus = null, array $details = []): self
    {
        return new self($reason, $httpStatus, $details);
    }
}
