<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Audit;

use Carbon\CarbonImmutable;

final readonly class AuditEntry
{
    /**
     * @param  array<string, mixed>  $context
     */
    public function __construct(
        public string $action,
        public ?int $tenantId = null,
        public ?int $actorId = null,
        public ?string $actorType = null,
        public ?string $subjectType = null,
        public int|string|null $subjectId = null,
        public array $context = [],
        public ?string $ip = null,
        public ?string $userAgent = null,
        public ?CarbonImmutable $occurredAt = null,
        public AuditOrigin $origin = AuditOrigin::Ui,
    ) {}
}
