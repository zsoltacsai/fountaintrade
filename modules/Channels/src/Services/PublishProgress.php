<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

final readonly class PublishProgress
{
    public function __construct(
        public PublishRequestResult $result,
        public int $requested,
        public ?int $nextCursor,
    ) {}

    /**
     * @return array{requested: int, next_cursor: int|null, result: array<string, int>}
     */
    public function toArray(): array
    {
        return ['requested' => $this->requested, 'next_cursor' => $this->nextCursor, 'result' => $this->result->toArray()];
    }
}
