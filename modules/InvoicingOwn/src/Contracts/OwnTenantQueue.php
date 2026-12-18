<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Contracts;

final readonly class OwnTenantQueue
{
    public function __construct(
        public int $tenantId,
        public int $pending,
        public int $rejected,
        public int $halted,
        public ?int $oldestPendingAgeSeconds,
        public bool $issuanceBlocked,
    ) {}
}
