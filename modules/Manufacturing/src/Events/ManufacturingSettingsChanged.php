<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Events;

use Carbon\CarbonImmutable;

final readonly class ManufacturingSettingsChanged
{
    public function __construct(
        public int $tenantId,
        public int $settingsId,
        public string $mode,
        public ?int $defaultLocationId,
        public int $overCompletionBasisPoints,
        public int $laborRatePerHour,
        public int $overheadRatePerHour,
        public bool $allowNegativeStock,
        public ?int $actorId,
        public CarbonImmutable $occurredAt,
    ) {}

    /**
     * @return array{tenant_id: int, settings_id: int, mode: string, default_location_id: int|null, over_completion_basis_points: int, labor_rate_per_hour: int, overhead_rate_per_hour: int, allow_negative_stock: bool, actor_id: int|null, occurred_at: string}
     */
    public function toAuditContext(): array
    {
        return [
            'tenant_id' => $this->tenantId,
            'settings_id' => $this->settingsId,
            'mode' => $this->mode,
            'default_location_id' => $this->defaultLocationId,
            'over_completion_basis_points' => $this->overCompletionBasisPoints,
            'labor_rate_per_hour' => $this->laborRatePerHour,
            'overhead_rate_per_hour' => $this->overheadRatePerHour,
            'allow_negative_stock' => $this->allowNegativeStock,
            'actor_id' => $this->actorId,
            'occurred_at' => $this->occurredAt->toIso8601String(),
        ];
    }
}
