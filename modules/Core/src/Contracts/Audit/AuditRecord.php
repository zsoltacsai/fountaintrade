<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Audit;

use Carbon\CarbonImmutable;

final readonly class AuditRecord
{
    /**
     * @param  array<string, mixed>  $context
     */
    public function __construct(
        public int $id,
        public string $action,
        public ?int $tenantId,
        public ?int $actorId,
        public ?string $actorType,
        public ?string $subjectType,
        public ?string $subjectId,
        public array $context,
        public ?string $ip,
        public ?string $userAgent,
        public CarbonImmutable $occurredAt,
        public AuditOrigin $origin = AuditOrigin::Ui,
    ) {}
}
