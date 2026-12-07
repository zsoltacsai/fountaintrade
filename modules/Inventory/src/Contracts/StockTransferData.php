<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Contracts;

use Carbon\CarbonImmutable;

final readonly class StockTransferData
{
    /**
     * @param  list<StockTransferLineData>  $lines
     */
    public function __construct(
        public int $id,
        public int $tenantId,
        public int $fromLocationId,
        public int $toLocationId,
        public ?string $note,
        public ?int $actorId,
        public CarbonImmutable $occurredAt,
        public array $lines,
    ) {}
}
