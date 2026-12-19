<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsFeeds\Services;

final readonly class FeedProductPage
{
    /**
     * @param  list<FeedProductRow>  $rows
     */
    public function __construct(
        public array $rows,
        public ?int $nextCursor,
    ) {}
}
