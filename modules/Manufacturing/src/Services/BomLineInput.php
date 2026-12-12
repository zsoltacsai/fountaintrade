<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Services;

final readonly class BomLineInput
{
    /**
     * @param  list<BomSubstituteInput>  $substitutes
     */
    public function __construct(
        public int $componentProductId,
        public string $quantity,
        public int $lossBasisPoints = 0,
        public ?string $note = null,
        public array $substitutes = [],
    ) {}
}
