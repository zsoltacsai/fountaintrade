<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Nav;

use RuntimeException;

final class NavSoftwareInvalid extends RuntimeException
{
    public const string MALFORMED_ID = 'malformed_software_id';

    public const string PLACEHOLDER_ID = 'placeholder_software_id';

    public const string INCOMPLETE = 'incomplete_software_data';

    private function __construct(public readonly string $reason)
    {
        parent::__construct('NAV software data refused: '.$reason);
    }

    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
