<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Contracts;

enum ReceiptSubmissionStatus: string
{
    case Queued = 'queued';
    case Submitting = 'submitting';
    case RetryScheduled = 'retry_scheduled';
    case Submitted = 'submitted';
    case Rejected = 'rejected';
    case Failed = 'failed';
    case Conflict = 'conflict';
    case NeedsCorrection = 'needs_correction';

    public function isInFlight(): bool
    {
        return in_array($this, [self::Queued, self::Submitting, self::RetryScheduled], true);
    }

    public function canBeRetriedManually(): bool
    {
        return in_array($this, [self::Rejected, self::Failed], true);
    }
}
