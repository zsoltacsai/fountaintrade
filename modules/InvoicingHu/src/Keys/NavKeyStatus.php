<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Keys;

use Carbon\CarbonImmutable;

final readonly class NavKeyStatus
{
    public function __construct(
        public bool $available,
        public bool $configured,
        public ?CarbonImmutable $changedAt,
        public ?CarbonImmutable $verifiedAt,
        public bool $pending,
        public ?string $lastAttemptCode,
        public ?CarbonImmutable $lastAttemptAt,
    ) {}
}
