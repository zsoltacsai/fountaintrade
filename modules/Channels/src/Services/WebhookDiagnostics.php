<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

use Carbon\CarbonImmutable;
use FountainTrade\Channels\Models\Connection;
use FountainTrade\Channels\Models\InboundEvent;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;

final readonly class WebhookDiagnostics
{
    public function __construct(private ManagesTenantContext $tenants) {}

    /**
     * @return list<array{tenant_id: int, connection_id: int, status: string, registered: bool, hooks: int, warning: string|null, overlap: bool, last_delivery_at: string|null, reminder: bool}>
     */
    public function report(?int $connectionId = null): array
    {
        $rows = [];

        $this->tenants->forEachTenant(function (string $tenantId) use ($connectionId, &$rows): void {
            $query = Connection::query()->orderBy('id');

            if ($connectionId !== null) {
                $query->whereKey($connectionId);
            }

            foreach ($query->get() as $connection) {
                $webhooks = is_array($connection->settings['webhooks'] ?? null) ? $connection->settings['webhooks'] : [];
                $ids = is_array($webhooks['ids'] ?? null) ? $webhooks['ids'] : [];
                $registeredAt = is_string($webhooks['registered_at'] ?? null) ? CarbonImmutable::parse($webhooks['registered_at']) : null;
                $last = InboundEvent::query()->where('connection_id', $connection->id)->max('received_at');

                $rows[] = [
                    'tenant_id' => (int) $tenantId,
                    'connection_id' => $connection->id,
                    'status' => $connection->status->value,
                    'registered' => $connection->webhook_key_hash !== null,
                    'hooks' => count($ids),
                    'warning' => is_string($webhooks['warning'] ?? null) ? $webhooks['warning'] : null,
                    'overlap' => $connection->webhook_previous_key_hash !== null,
                    'last_delivery_at' => is_string($last) ? CarbonImmutable::parse($last)->toIso8601String() : null,
                    'reminder' => $registeredAt !== null && $registeredAt->diffInDays(now(), true) >= Webhooks::REMINDER_DAYS,
                ];
            }
        });

        return $rows;
    }
}
