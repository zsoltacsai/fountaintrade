<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Keys;

use Carbon\CarbonImmutable;

final readonly class NavProductionApprovalStatus
{
    public function __construct(
        public bool $platformEnabled,
        public bool $approved,
        public ?CarbonImmutable $approvedAt,
        public string $legalName,
        public ?string $taxNumber,
        public int $openWork,
    ) {}
}
