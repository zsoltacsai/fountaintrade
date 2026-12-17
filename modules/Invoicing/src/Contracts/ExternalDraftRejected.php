<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts;

use RuntimeException;

final class ExternalDraftRejected extends RuntimeException
{
    /**
     * @param  array<string, string>  $details
     */
    private function __construct(public readonly string $reason, public readonly array $details = [])
    {
        parent::__construct($reason);
    }

    /**
     * @param  array<string, string>  $details
     */
    public static function because(string $reason, array $details = []): self
    {
        return new self($reason, $details);
    }
}
