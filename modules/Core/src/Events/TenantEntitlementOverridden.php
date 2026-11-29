<?php

declare(strict_types=1);

namespace FountainTrade\Core\Events;

use Carbon\CarbonImmutable;

final readonly class TenantEntitlementOverridden
{
    public function __construct(
        public int $tenantId,
        public string $type,
        public string $key,
        public int|bool|null $previous,
        public int|bool|null $current,
        public ?string $actor,
        public ?string $source,
        public CarbonImmutable $occurredAt,
    ) {}

    /**
     * @return array{tenant_id: int, type: string, key: string, previous: int|bool|null, current: int|bool|null, actor: string|null, source: string|null, occurred_at: string}
     */
    public function toAuditContext(): array
    {
        return [
            'tenant_id' => $this->tenantId,
            'type' => $this->type,
            'key' => $this->key,
            'previous' => $this->previous,
            'current' => $this->current,
            'actor' => $this->actor,
            'source' => $this->source,
            'occurred_at' => $this->occurredAt->toIso8601String(),
        ];
    }
}
