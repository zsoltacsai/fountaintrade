<?php

declare(strict_types=1);

namespace FountainTrade\Cash\Contracts;

use Carbon\CarbonImmutable;

final readonly class CashMovementData
{
    public function __construct(
        public int $id,
        public int $tenantId,
        public int $sessionId,
        public CashMovementType $type,
        public int $amount,
        public string $currencyCode,
        public ?string $reference,
        public ?string $note,
        public ?int $actorId,
        public CarbonImmutable $occurredAt,
    ) {}
}
