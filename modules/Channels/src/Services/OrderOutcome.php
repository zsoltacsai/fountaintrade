<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

enum OrderOutcome: string
{
    case Created = 'created';
    case Updated = 'updated';
    case Unchanged = 'unchanged';
    case Discarded = 'discarded';
    case Skipped = 'skipped';
    case Cancelled = 'cancelled';
    case ChangedAfterApproval = 'changed_after_approval';
    case NeedsReread = 'needs_reread';
    case Throttled = 'throttled';
}
