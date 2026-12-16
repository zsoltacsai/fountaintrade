<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Profile;

use RuntimeException;

final class ReportingUnavailable extends RuntimeException
{
    public static function notImplemented(): self
    {
        return new self('The Hungarian tax authority reporting is not available yet.');
    }
}
