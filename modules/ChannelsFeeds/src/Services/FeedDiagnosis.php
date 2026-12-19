<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsFeeds\Services;

final readonly class FeedDiagnosis
{
    /**
     * @param  list<string>  $blockers
     * @param  list<string>  $warnings
     */
    public function __construct(
        public array $blockers,
        public array $warnings,
    ) {}
}
