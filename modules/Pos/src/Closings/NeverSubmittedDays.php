<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Closings;

use Carbon\CarbonImmutable;
use FountainTrade\Pos\Contracts\SubmittedDayLookup;

final readonly class NeverSubmittedDays implements SubmittedDayLookup
{
    public function isSubmitted(int $locationId, CarbonImmutable $at): bool
    {
        return false;
    }
}
