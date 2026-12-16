<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Keys;

use FountainTrade\InvoicingHu\Nav\NavCallOutcome;

final readonly class NavKeyAttempt
{
    public function __construct(
        public bool $activated,
        public ?NavCallOutcome $outcome,
        public ?string $code,
    ) {}
}
