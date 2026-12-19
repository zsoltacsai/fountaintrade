<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Services;

use RuntimeException;

final class ReceiptProductionRefused extends RuntimeException
{
    public const string UNAVAILABLE = 'unavailable';

    public const string TWO_FACTOR_REQUIRED = 'two_factor_required';

    public const string PASSWORD_INVALID = 'password_invalid';

    public const string CONFIRMATION_MISMATCH = 'confirmation_mismatch';

    public const string NOT_APPROVED = 'not_approved';

    public const string CREDENTIALS_INCOMPLETE = 'credentials_incomplete';

    public const string TAX_NUMBER_MISMATCH = 'tax_number_mismatch';

    public const string VERIFICATION_FAILED = 'verification_failed';

    public const string PRODUCTION_WORK_OPEN = 'production_work_open';

    private function __construct(public readonly string $reason)
    {
        parent::__construct('NAV eNyugta production management refused: '.$reason);
    }

    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
