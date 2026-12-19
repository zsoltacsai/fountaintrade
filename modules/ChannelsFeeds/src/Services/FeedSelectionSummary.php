<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsFeeds\Services;

final readonly class FeedSelectionSummary
{
    public function __construct(
        public int $inFeed,
        public int $leftOut,
        public int $total,
        public ?int $problems,
        public ?int $warnings,
    ) {}
}
