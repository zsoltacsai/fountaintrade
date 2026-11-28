<?php

declare(strict_types=1);

namespace FountainTrade\Core\Events;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Features\FeatureChangeOrigin;
use FountainTrade\Core\Contracts\Features\FeatureScope;

final readonly class FeatureFlagChanged
{
    public function __construct(
        public string $flag,
        public FeatureScope $scope,
        public ?bool $previous,
        public ?bool $current,
        public FeatureChangeOrigin $origin,
        public CarbonImmutable $occurredAt,
    ) {}

    /**
     * @return array{flag: string, scope: string, scope_id: string|null, previous: bool|null, current: bool|null, actor: string, source: string, reason: string|null, occurred_at: string}
     */
    public function toAuditContext(): array
    {
        return [
            'flag' => $this->flag,
            'scope' => $this->scope->type->value,
            'scope_id' => $this->scope->id === '' ? null : $this->scope->id,
            'previous' => $this->previous,
            'current' => $this->current,
            'actor' => $this->origin->actor,
            'source' => $this->origin->source,
            'reason' => $this->origin->reason,
            'occurred_at' => $this->occurredAt->toIso8601String(),
        ];
    }
}
