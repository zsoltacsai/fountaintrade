<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Services;

use Carbon\CarbonImmutable;
use FountainTrade\Pos\Contracts\SubmittedDayLookup;
use FountainTrade\ReceiptData\Contracts\NavEnvironment;
use FountainTrade\ReceiptData\Contracts\ReceiptSubmissionStatus;
use FountainTrade\ReceiptData\Models\ReceiptSubmission;

final readonly class ReceiptSubmittedDays implements SubmittedDayLookup
{
    public function isSubmitted(int $locationId, CarbonImmutable $at): bool
    {
        return ReceiptSubmission::query()
            ->where('applicable_date', $at->setTimezone('Europe/Budapest')->toDateString())
            ->where('environment', NavEnvironment::Production->value)
            ->whereIn('status', [ReceiptSubmissionStatus::Submitted->value, ReceiptSubmissionStatus::NeedsCorrection->value])
            ->sharedLock()
            ->first(['id']) !== null;
    }
}
