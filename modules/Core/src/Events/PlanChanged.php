<?php

declare(strict_types=1);

namespace FountainTrade\Core\Events;

use Carbon\CarbonImmutable;

final readonly class PlanChanged
{
    /**
     * @param  list<string>  $previousAddons
     * @param  list<string>  $newAddons
     */
    public function __construct(
        public int $tenantId,
        public ?string $previousPlan,
        public string $newPlan,
        public array $previousAddons,
        public array $newAddons,
        public ?string $actor,
        public ?string $source,
        public CarbonImmutable $occurredAt,
    ) {}

    /**
     * @return array{tenant_id: int, previous_plan: string|null, new_plan: string, previous_addons: list<string>, new_addons: list<string>, actor: string|null, source: string|null, occurred_at: string}
     */
    public function toAuditContext(): array
    {
        return [
            'tenant_id' => $this->tenantId,
            'previous_plan' => $this->previousPlan,
            'new_plan' => $this->newPlan,
            'previous_addons' => $this->previousAddons,
            'new_addons' => $this->newAddons,
            'actor' => $this->actor,
            'source' => $this->source,
            'occurred_at' => $this->occurredAt->toIso8601String(),
        ];
    }
}
