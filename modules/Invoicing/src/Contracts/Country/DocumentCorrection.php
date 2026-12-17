<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts\Country;

final readonly class DocumentCorrection
{
    /**
     * @param  list<CorrectionLine>  $lines
     */
    public function __construct(
        public int $modificationIndex,
        public array $lines,
    ) {}
}
