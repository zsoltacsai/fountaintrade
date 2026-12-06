<?php

declare(strict_types=1);

namespace FountainTrade\Import\Reading;

final readonly class SourceRow
{
    /**
     * @param  list<string>  $cells
     * @param  list<int>  $numeric
     * @param  list<int>  $formulas
     */
    public function __construct(
        public array $cells,
        public array $numeric = [],
        public array $formulas = [],
        public bool $date1904 = false,
    ) {}
}
