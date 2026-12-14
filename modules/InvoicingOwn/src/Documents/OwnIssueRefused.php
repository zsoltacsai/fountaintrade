<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Documents;

use RuntimeException;

final class OwnIssueRefused extends RuntimeException
{
    /**
     * @param  list<string>  $details
     */
    private function __construct(public readonly string $reason, public readonly array $details)
    {
        parent::__construct('The own invoice issue was refused.');
    }

    /**
     * @param  list<string>  $details
     */
    public static function because(string $reason, array $details = []): self
    {
        return new self($reason, $details);
    }
}
