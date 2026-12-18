<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Contracts;

final readonly class IssuanceDeadlineReport
{
    public function __construct(
        public ?string $invalidThreshold,
        public int $blockedTenants,
    ) {}
}
