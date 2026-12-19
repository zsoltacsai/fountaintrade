<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

final readonly class PublishSummary
{
    public function __construct(
        public int $total,
        public int $selected,
        public int $toCreate,
        public int $toUpdate,
        public int $pending,
        public int $problems,
        public int $matched,
        public int $leftOut,
        public bool $exact,
    ) {}

    /**
     * @return array{total: int, selected: int, to_create: int, to_update: int, pending: int, problems: int, matched: int, left_out: int, exact: bool}
     */
    public function toArray(): array
    {
        return [
            'total' => $this->total,
            'selected' => $this->selected,
            'to_create' => $this->toCreate,
            'to_update' => $this->toUpdate,
            'pending' => $this->pending,
            'problems' => $this->problems,
            'matched' => $this->matched,
            'left_out' => $this->leftOut,
            'exact' => $this->exact,
        ];
    }
}
