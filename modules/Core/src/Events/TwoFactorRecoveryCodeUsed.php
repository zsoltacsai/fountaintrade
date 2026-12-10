<?php

declare(strict_types=1);

namespace FountainTrade\Core\Events;

use Carbon\CarbonImmutable;

final readonly class TwoFactorRecoveryCodeUsed
{
    public function __construct(
        public int $userId,
        public int $remaining,
        public CarbonImmutable $occurredAt,
    ) {}

    /**
     * @return array{remaining: int}
     */
    public function toAuditContext(): array
    {
        return ['remaining' => $this->remaining];
    }
}
