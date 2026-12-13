<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Events;

use Carbon\CarbonImmutable;

final readonly class NavTechnicalUserCredentialsChanged
{
    /**
     * @param  list<string>  $set
     * @param  list<string>  $changed
     * @param  list<string>  $removed
     */
    public function __construct(
        public int $tenantId,
        public ?int $actorId,
        public array $set,
        public array $changed,
        public array $removed,
        public CarbonImmutable $occurredAt,
        public string $environment = 'test',
    ) {}

    /**
     * @return array{tenant_id: int, actor_id: int|null, set: list<string>, changed: list<string>, removed: list<string>, occurred_at: string, environment: string}
     */
    public function toAuditContext(): array
    {
        return [
            'tenant_id' => $this->tenantId,
            'actor_id' => $this->actorId,
            'set' => $this->set,
            'changed' => $this->changed,
            'removed' => $this->removed,
            'occurred_at' => $this->occurredAt->toIso8601String(),
            'environment' => $this->environment,
        ];
    }
}
