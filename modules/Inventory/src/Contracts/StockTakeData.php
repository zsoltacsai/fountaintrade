<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Contracts;

use Carbon\CarbonImmutable;

final readonly class StockTakeData
{
    /**
     * @param  list<StockTakeLineData>  $lines
     */
    public function __construct(
        public int $id,
        public int $tenantId,
        public int $locationId,
        public StockTakeStatus $status,
        public ?string $note,
        public ?int $createdBy,
        public CarbonImmutable $openedAt,
        public ?CarbonImmutable $closedAt,
        public array $lines,
    ) {}
}
