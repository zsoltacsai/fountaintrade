<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Audit;

use Carbon\CarbonImmutable;

final readonly class AuditFilter
{
    public function __construct(
        public ?string $action = null,
        public ?int $actorId = null,
        public ?CarbonImmutable $from = null,
        public ?CarbonImmutable $until = null,
        public ?AuditOrigin $origin = null,
    ) {}
}
