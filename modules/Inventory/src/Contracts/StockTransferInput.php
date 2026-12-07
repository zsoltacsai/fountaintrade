<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Contracts;

final readonly class StockTransferInput
{
    /**
     * @param  list<StockTransferLineInput>  $lines
     */
    public function __construct(
        public int $fromLocationId,
        public int $toLocationId,
        public array $lines,
        public ?string $note = null,
        public ?int $actorId = null,
    ) {}
}
