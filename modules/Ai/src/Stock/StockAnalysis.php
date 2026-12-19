<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Stock;

use Carbon\CarbonImmutable;

final readonly class StockAnalysis
{
    /**
     * @param  list<StockFinding>  $findings
     */
    public function __construct(
        public array $findings,
        public int $analysedPairs,
        public bool $truncated,
        public CarbonImmutable $generatedAt,
    ) {}

    /**
     * @param  list<FindingKind>  $kinds
     */
    public function only(array $kinds): self
    {
        if ($kinds === []) {
            return $this;
        }

        return new self(
            array_values(array_filter($this->findings, static fn (StockFinding $finding): bool => in_array($finding->kind, $kinds, true))),
            $this->analysedPairs,
            $this->truncated,
            $this->generatedAt,
        );
    }
}
