<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Tests\Concerns;

use Carbon\CarbonImmutable;
use FountainTrade\Pos\Contracts\SubmittedDayLookup;

final class SubmittedDaysFake implements SubmittedDayLookup
{
    public int $calls = 0;

    /**
     * @param  list<string>  $localDates
     */
    public function __construct(private readonly array $localDates, private readonly string $timezone = 'Europe/Budapest', private readonly bool $everyDay = false) {}

    public function isSubmitted(int $locationId, CarbonImmutable $at): bool
    {
        $this->calls++;

        return $this->everyDay || in_array($at->setTimezone($this->timezone)->toDateString(), $this->localDates, true);
    }
}
