<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts\Country;

enum TaxReportingState: string
{
    case Pending = 'pending';
    case Submitting = 'submitting';
    case AwaitingResult = 'awaiting_result';
    case Accepted = 'accepted';
    case AcceptedWithWarnings = 'accepted_with_warnings';
    case Rejected = 'rejected';
    case Unknown = 'unknown';
    case RetryLater = 'retry_later';
    case Halted = 'halted';
}
