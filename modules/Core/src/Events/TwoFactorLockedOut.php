<?php

declare(strict_types=1);

namespace FountainTrade\Core\Events;

use Carbon\CarbonImmutable;

final readonly class TwoFactorLockedOut
{
    public const string STAGE_CHALLENGE = 'challenge';

    public const string STAGE_CONFIRMATION = 'confirmation';

    public function __construct(
        public int $userId,
        public string $stage,
        public int $retryAfterSeconds,
        public CarbonImmutable $occurredAt,
    ) {}

    /**
     * @return array{stage: string, retry_after_seconds: int}
     */
    public function toAuditContext(): array
    {
        return ['stage' => $this->stage, 'retry_after_seconds' => $this->retryAfterSeconds];
    }
}
