<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

final readonly class ChannelProductPage
{
    /**
     * @param  list<ChannelProductRow>  $rows
     */
    public function __construct(
        public array $rows,
        public ?int $nextCursor,
    ) {}
}
