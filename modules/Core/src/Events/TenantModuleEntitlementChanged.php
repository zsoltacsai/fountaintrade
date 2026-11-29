<?php

declare(strict_types=1);

namespace FountainTrade\Core\Events;

use Carbon\CarbonImmutable;

final readonly class TenantModuleEntitlementChanged
{
    public function __construct(
        public int $tenantId,
        public string $module,
        public ?bool $previous,
        public ?bool $current,
        public ?string $actor,
        public ?string $source,
        public CarbonImmutable $occurredAt,
    ) {}

    /**
     * @return array{tenant_id: int, module: string, previous: bool|null, current: bool|null, actor: string|null, source: string|null, occurred_at: string}
     */
    public function toAuditContext(): array
    {
        return [
            'tenant_id' => $this->tenantId,
            'module' => $this->module,
            'previous' => $this->previous,
            'current' => $this->current,
            'actor' => $this->actor,
            'source' => $this->source,
            'occurred_at' => $this->occurredAt->toIso8601String(),
        ];
    }
}
