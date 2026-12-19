<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Services;

use Carbon\CarbonImmutable;

final readonly class ReceiptProductionApprovalStatus
{
    public function __construct(
        public bool $platformEnabled,
        public bool $approved,
        public ?CarbonImmutable $approvedAt,
        public string $legalName,
        public ?string $taxNumber,
        public int $openWork,
        public bool $credentialsConfigured,
        public ?CarbonImmutable $credentialsVerifiedAt,
    ) {}
}
