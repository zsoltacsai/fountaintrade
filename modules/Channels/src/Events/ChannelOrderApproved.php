<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Events;

use Carbon\CarbonImmutable;

final readonly class ChannelOrderApproved
{
    /**
     * @param  list<int>  $productIds
     */
    public function __construct(
        public int $tenantId,
        public int $connectionId,
        public int $orderId,
        public int $locationId,
        public array $productIds,
        public ?int $actorId,
        public CarbonImmutable $occurredAt,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toAuditContext(): array
    {
        return [
            'tenant_id' => $this->tenantId,
            'connection_id' => $this->connectionId,
            'order_id' => $this->orderId,
            'location_id' => $this->locationId,
            'product_count' => count($this->productIds),
            'actor_id' => $this->actorId,
            'occurred_at' => $this->occurredAt->toIso8601String(),
        ];
    }
}
