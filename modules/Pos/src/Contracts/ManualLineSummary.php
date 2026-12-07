<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Contracts;

final readonly class ManualLineSummary
{
    public function __construct(
        public int $salesLineCount = 0,
        public int $salesGross = 0,
        public int $returnsLineCount = 0,
        public int $returnsGross = 0,
    ) {}
}
