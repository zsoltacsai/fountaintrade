<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Prices;

use RuntimeException;

final class InvalidPriceVersion extends RuntimeException
{
    public const string DISABLED = 'disabled';

    public const string NOT_FOUND = 'not_found';

    public const string NOT_DRAFT = 'not_draft';

    public const string NOT_NEWER = 'not_newer';

    public const string INCOMPLETE = 'incomplete';

    private function __construct(public readonly string $reason)
    {
        parent::__construct('price_version.'.$reason);
    }

    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
