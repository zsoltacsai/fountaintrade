<?php

declare(strict_types=1);

namespace FountainTrade\Core\Events;

use Carbon\CarbonImmutable;

final readonly class TenantProfileUpdated
{
    /**
     * @param  list<string>  $changedFields
     */
    public function __construct(
        public int $tenantId,
        public int $actorId,
        public array $changedFields,
        public ?string $previousTimezone,
        public ?string $timezone,
        public CarbonImmutable $occurredAt,
    ) {}

    /**
     * @return array{tenant_id: int, actor_id: int, changed_fields: list<string>, previous_timezone?: string, timezone?: string, occurred_at: string}
     */
    public function toAuditContext(): array
    {
        return [
            'tenant_id' => $this->tenantId,
            'actor_id' => $this->actorId,
            'changed_fields' => $this->changedFields,
            ...($this->timezone === null ? [] : ['previous_timezone' => $this->previousTimezone ?? '', 'timezone' => $this->timezone]),
            'occurred_at' => $this->occurredAt->toIso8601String(),
        ];
    }
}
