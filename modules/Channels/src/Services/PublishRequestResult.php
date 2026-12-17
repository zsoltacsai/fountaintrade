<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

final readonly class PublishRequestResult
{
    public function __construct(
        public int $reserved = 0,
        public int $refreshed = 0,
        public int $already = 0,
        public int $skipped = 0,
        public int $conflicts = 0,
        public int $notFound = 0,
    ) {}

    public function with(string $field): self
    {
        return new self(
            $this->reserved + ($field === 'reserved' ? 1 : 0),
            $this->refreshed + ($field === 'refreshed' ? 1 : 0),
            $this->already + ($field === 'already' ? 1 : 0),
            $this->skipped + ($field === 'skipped' ? 1 : 0),
            $this->conflicts + ($field === 'conflicts' ? 1 : 0),
            $this->notFound + ($field === 'notFound' ? 1 : 0),
        );
    }

    /**
     * @return array{reserved: int, refreshed: int, already: int, skipped: int, conflicts: int, not_found: int}
     */
    public function toArray(): array
    {
        return [
            'reserved' => $this->reserved,
            'refreshed' => $this->refreshed,
            'already' => $this->already,
            'skipped' => $this->skipped,
            'conflicts' => $this->conflicts,
            'not_found' => $this->notFound,
        ];
    }
}
