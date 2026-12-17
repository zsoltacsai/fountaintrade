<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts\Country;

enum TaxReportNotSentReason: string
{
    case RetryLater = 'retry_later';
    case Halted = 'halted';
    case Rejected = 'rejected';
}
