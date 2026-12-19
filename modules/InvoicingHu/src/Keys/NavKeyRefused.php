<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Keys;

use RuntimeException;

final class NavKeyRefused extends RuntimeException
{
    public const string UNAVAILABLE = 'unavailable';

    public const string TWO_FACTOR_REQUIRED = 'two_factor_required';

    public const string PASSWORD_INVALID = 'password_invalid';

    public const string CREDENTIALS_INCOMPLETE = 'credentials_incomplete';

    public const string TAX_NUMBER_MISMATCH = 'tax_number_mismatch';

    public const string NOTHING_PENDING = 'nothing_pending';

    public const string SOFTWARE_NOT_READY = 'software_not_ready';

    public const string CONFIRMATION_MISMATCH = 'confirmation_mismatch';

    public const string PRODUCTION_WORK_OPEN = 'production_work_open';

    private function __construct(public readonly string $reason)
    {
        parent::__construct('NAV key management refused: '.$reason);
    }

    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
