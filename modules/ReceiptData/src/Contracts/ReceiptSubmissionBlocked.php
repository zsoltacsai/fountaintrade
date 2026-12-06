<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Contracts;

use RuntimeException;

final class ReceiptSubmissionBlocked extends RuntimeException
{
    /**
     * @param  list<string>  $requirements
     */
    private function __construct(public readonly array $requirements)
    {
        parent::__construct('Receipt data submission is blocked: '.implode(', ', $requirements).'.');
    }

    /**
     * @param  list<string>  $requirements
     */
    public static function because(array $requirements): self
    {
        return new self(array_values(array_unique($requirements)));
    }
}
