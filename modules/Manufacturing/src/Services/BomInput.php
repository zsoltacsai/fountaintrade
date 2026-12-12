<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Services;

use FountainTrade\Manufacturing\Contracts\BomFulfilment;

final readonly class BomInput
{
    /**
     * @param  list<BomLineInput>  $lines
     * @param  list<BomOutputInput>  $outputs
     */
    public function __construct(
        public int $productId,
        public string $outputQuantity,
        public BomFulfilment $fulfilment,
        public ?string $name = null,
        public ?string $note = null,
        public ?string $validFrom = null,
        public ?string $validTo = null,
        public array $lines = [],
        public array $outputs = [],
        public ?int $laborMinutes = null,
        public ?int $laborCostFixed = null,
        public ?int $overheadCostFixed = null,
        public bool $costsProvided = false,
    ) {}
}
