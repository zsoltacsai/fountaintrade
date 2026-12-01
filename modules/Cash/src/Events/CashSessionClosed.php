<?php

declare(strict_types=1);

namespace FountainTrade\Cash\Events;

use Carbon\CarbonImmutable;

final readonly class CashSessionClosed
{
    public function __construct(
        public int $tenantId,
        public int $sessionId,
        public int $registerId,
        public int $expectedCash,
        public int $countedCash,
        public int $difference,
        public ?int $actorId,
        public CarbonImmutable $occurredAt,
    ) {}

    /**
     * @return array{tenant_id: int, session_id: int, register_id: int, expected_cash: int, counted_cash: int, difference: int, actor_id: int|null, occurred_at: string}
     */
    public function toAuditContext(): array
    {
        return [
            'tenant_id' => $this->tenantId,
            'session_id' => $this->sessionId,
            'register_id' => $this->registerId,
            'expected_cash' => $this->expectedCash,
            'counted_cash' => $this->countedCash,
            'difference' => $this->difference,
            'actor_id' => $this->actorId,
            'occurred_at' => $this->occurredAt->toIso8601String(),
        ];
    }
}
