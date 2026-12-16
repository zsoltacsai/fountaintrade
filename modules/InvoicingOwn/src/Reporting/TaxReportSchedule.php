<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Reporting;

final class TaxReportSchedule
{
    public const array CHECK_SECONDS = [5, 15, 60, 300];

    public const int CHECK_STEADY_SECONDS = 900;

    public const int UNKNOWN_WAIT_SECONDS = 300;

    public const int LEASE_SECONDS = 120;

    public const int STALE_SUBMISSION_SECONDS = 600;

    public const int PDF_WAIT_SECONDS = 60;

    public const int UNAVAILABLE_WAIT_SECONDS = 900;

    public static function checkDelay(int $checks): int
    {
        return self::CHECK_SECONDS[$checks] ?? self::CHECK_STEADY_SECONDS;
    }
}
