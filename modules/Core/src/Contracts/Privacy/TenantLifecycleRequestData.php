<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Privacy;

use Carbon\CarbonImmutable;

final readonly class TenantLifecycleRequestData
{
    /**
     * @param  array<string, mixed>  $outcome
     */
    public function __construct(
        public int $id,
        public int $tenantId,
        public TenantLifecycleType $type,
        public TenantLifecycleStatus $status,
        public ?int $requestedBy,
        public CarbonImmutable $requestedAt,
        public ?CarbonImmutable $scheduledFor,
        public ?CarbonImmutable $expiresAt,
        public ?CarbonImmutable $completedAt,
        public array $outcome,
    ) {}
}
