<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Contracts;

final readonly class ChannelHealthReport
{
    /**
     * @param  array<string, int>  $byStatus
     */
    public function __construct(
        public int $total,
        public array $byStatus,
        public int $live,
        public int $shadow,
        public int $degradedTooLong,
        public int $degradedAfterHours,
    ) {}
}
