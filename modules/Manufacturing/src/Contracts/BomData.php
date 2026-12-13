<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Contracts;

final readonly class BomData
{
    /**
     * @param  list<BomLineData>  $lines
     * @param  list<BomOutputData>  $outputs
     */
    public function __construct(
        public int $id,
        public int $tenantId,
        public int $productId,
        public int $version,
        public BomStatus $status,
        public ?string $name,
        public string $outputQuantity,
        public ?string $validFrom,
        public ?string $validTo,
        public BomFulfilment $fulfilment,
        public ?string $note,
        public array $lines = [],
        public array $outputs = [],
        public ?int $laborMinutes = null,
        public ?int $laborCostFixed = null,
        public ?int $overheadCostFixed = null,
    ) {}
}
