<?php

declare(strict_types=1);

namespace FountainTrade\Cash\Events;

use Carbon\CarbonImmutable;
use FountainTrade\Cash\Contracts\CashMovementType;

final readonly class CashMovementRecorded
{
    public function __construct(
        public int $tenantId,
        public int $sessionId,
        public int $movementId,
        public CashMovementType $type,
        public int $amount,
        public ?string $reference,
        public ?int $actorId,
        public CarbonImmutable $occurredAt,
    ) {}

    /**
     * @return array{tenant_id: int, session_id: int, movement_id: int, type: string, amount: int, reference: string|null, actor_id: int|null, occurred_at: string}
     */
    public function toAuditContext(): array
    {
        return [
            'tenant_id' => $this->tenantId,
            'session_id' => $this->sessionId,
            'movement_id' => $this->movementId,
            'type' => $this->type->value,
            'amount' => $this->amount,
            'reference' => $this->reference,
            'actor_id' => $this->actorId,
            'occurred_at' => $this->occurredAt->toIso8601String(),
        ];
    }
}
