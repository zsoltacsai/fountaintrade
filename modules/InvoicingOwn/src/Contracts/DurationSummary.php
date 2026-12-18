<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Contracts;

final readonly class DurationSummary
{
    public function __construct(
        public int $samples,
        public ?int $medianSeconds,
        public ?int $p95Seconds,
    ) {}
}
