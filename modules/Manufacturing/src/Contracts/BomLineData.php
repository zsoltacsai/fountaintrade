<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Contracts;

final readonly class BomLineData
{
    /**
     * @param  list<BomSubstituteData>  $substitutes
     */
    public function __construct(
        public int $id,
        public int $lineNo,
        public int $componentProductId,
        public string $quantity,
        public int $lossBasisPoints,
        public ?string $note,
        public array $substitutes = [],
    ) {}
}
