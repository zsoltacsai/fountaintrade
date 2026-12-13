<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts\Country;

enum TaxReportOutcomeKind: string
{
    case Accepted = 'accepted';
    case AcceptedWithWarnings = 'accepted_with_warnings';
    case Rejected = 'rejected';
    case RetryLater = 'retry_later';
    case Halted = 'halted';
}
