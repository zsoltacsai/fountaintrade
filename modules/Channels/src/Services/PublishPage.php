<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

final readonly class PublishPage
{
    /**
     * @param  list<PublishRow>  $rows
     */
    public function __construct(
        public array $rows,
        public ?int $nextCursor,
    ) {}
}
