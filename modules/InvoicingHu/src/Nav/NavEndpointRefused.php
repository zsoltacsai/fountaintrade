<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Nav;

use RuntimeException;

final class NavEndpointRefused extends RuntimeException
{
    public const string PRODUCTION_DISABLED = 'production_disabled';

    public const string HOST_NOT_ALLOWED = 'host_not_allowed';

    private function __construct(public readonly string $reason)
    {
        parent::__construct('NAV endpoint refused: '.$reason);
    }

    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
