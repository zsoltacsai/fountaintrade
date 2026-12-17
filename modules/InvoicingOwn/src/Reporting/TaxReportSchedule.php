<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Reporting;

final class TaxReportSchedule
{
    public const array CHECK_SECONDS = [5, 15, 60, 300];

    public const int CHECK_STEADY_SECONDS = 900;

    /** @var list<int> */
    public const array UNKNOWN_WAIT_SECONDS = [300, 600, 900, 1800, 3600];

    /** @var list<int> */
    public const array RESUBMIT_WAIT_SECONDS = [60, 300, 900, 3600];

    public const int MAX_SUBMISSIONS = 5;

    public const int MAX_LOOKUP_FAILURES = 6;

    public const int LEASE_SECONDS = 120;

    public const int STALE_SUBMISSION_SECONDS = 600;

    public const int PDF_WAIT_SECONDS = 60;

    public const int UNAVAILABLE_WAIT_SECONDS = 900;

    public static function unknownDelay(int $step): int
    {
        return self::waitFor(self::UNKNOWN_WAIT_SECONDS, $step);
    }

    public static function resubmitDelay(int $attempts): int
    {
        return self::waitFor(self::RESUBMIT_WAIT_SECONDS, $attempts);
    }

    public static function checkDelay(int $checks): int
    {
        return self::CHECK_SECONDS[$checks] ?? self::CHECK_STEADY_SECONDS;
    }

    /**
     * @param  list<int>  $waits
     */
    private static function waitFor(array $waits, int $step): int
    {
        return $waits[min(max($step, 1), count($waits)) - 1];
    }
}
