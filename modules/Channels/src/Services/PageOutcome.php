<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

final readonly class PageOutcome
{
    public function __construct(public bool $more, public int $delaySeconds = 0) {}
}
