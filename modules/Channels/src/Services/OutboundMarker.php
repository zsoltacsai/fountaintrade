<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

use FountainTrade\Channels\Contracts\ConnectionStatus;
use FountainTrade\Channels\Contracts\LinkStatus;
use FountainTrade\Channels\Models\Connection;
use FountainTrade\Channels\Models\OutboundItem;
use FountainTrade\Channels\Models\ProductLink;
use Illuminate\Support\Facades\DB;

final readonly class OutboundMarker
{
    private const array MARKABLE = [
        ConnectionStatus::Active,
        ConnectionStatus::Paused,
        ConnectionStatus::Degraded,
        ConnectionStatus::AuthFailed,
    ];

    /**
     * @return list<int>
     */
    public function markStock(int $tenantId, int $productId, ?int $locationId): array
    {
        return $this->markProduct($tenantId, $productId, $locationId, OutboundItem::KIND_STOCK);
    }

    /**
     * @return list<int>
     */
    public function markPrice(int $tenantId, int $productId): array
    {
        return $this->markProduct($tenantId, $productId, null, OutboundItem::KIND_PRICE);
    }

    /**
     * @return list<int>
     */
    private function markProduct(int $tenantId, int $productId, ?int $locationId, string $kind): array
    {
        $links = ProductLink::query()->withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('product_id', $productId)
            ->where('status', LinkStatus::Linked->value)
            ->whereNotNull('external_id')
            ->get(['id', 'connection_id']);

        if ($links->isEmpty()) {
            return [];
        }

        $connections = Connection::query()->withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereIn('id', $links->pluck('connection_id')->unique()->all())
            ->whereIn('status', array_map(static fn (ConnectionStatus $status): string => $status->value, self::MARKABLE))
            ->get()
            ->keyBy('id');

        $locations = DB::table('channels_connection_locations')
            ->where('tenant_id', $tenantId)
            ->whereIn('connection_id', $connections->keys()->all())
            ->get(['connection_id', 'location_id'])
            ->groupBy('connection_id');

        $touched = [];

        foreach ($links as $link) {
            $connection = $connections->get($link->connection_id);

            if ($connection === null) {
                continue;
            }

            if ($kind === OutboundItem::KIND_PRICE) {
                $settings = OutboundSettingsData::of($connection, []);

                if (! $settings->priceSync || $settings->priceSource !== OutboundSettingsData::SOURCE_VENDOLUM) {
                    continue;
                }
            } else {
                $connected = $locations->get($connection->id);

                if ($connected === null || ($locationId !== null && ! $connected->contains('location_id', $locationId))) {
                    continue;
                }
            }

            $this->upsert($tenantId, $connection, $link->id, $kind);
            $touched[$connection->id] = $connection->id;
        }

        return array_values($touched);
    }

    /**
     * @param  list<int>  $linkIds
     */
    public function markLinks(int $tenantId, array $linkIds, string $kind = OutboundItem::KIND_STOCK): void
    {
        if ($linkIds === []) {
            return;
        }

        $links = ProductLink::query()->withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereIn('id', $linkIds)
            ->get(['id', 'connection_id']);

        $connections = Connection::query()->withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereIn('id', $links->pluck('connection_id')->unique()->all())
            ->get()
            ->keyBy('id');

        foreach ($links as $link) {
            $connection = $connections->get($link->connection_id);

            if ($connection !== null) {
                $this->upsert($tenantId, $connection, $link->id, $kind);
            }
        }
    }

    private function upsert(int $tenantId, Connection $connection, int $linkId, string $kind): void
    {
        $settings = OutboundSettingsData::of($connection, []);
        $now = now();

        DB::statement(
            'INSERT INTO channels_outbound_items (tenant_id, connection_id, link_id, kind, status, dirty_at, not_before, attempts, created_at, updated_at) '
            .'VALUES (?, ?, ?, ?, ?, ?, ?, 0, ?, ?) '
            .'ON DUPLICATE KEY UPDATE '
            .'not_before = IF(status = ? AND attempts = 0, not_before, VALUES(not_before)), '
            .'status = VALUES(status), dirty_at = VALUES(dirty_at), attempts = 0, last_error_code = NULL, '
            .'claimed_by = NULL, claimed_until = NULL, computed_quantity = NULL, computed_at = NULL, updated_at = VALUES(updated_at)',
            [
                $tenantId, $connection->id, $linkId, $kind, OutboundItem::DIRTY,
                $now, $now->copy()->addSeconds($settings->delaySeconds), $now, $now,
                OutboundItem::DIRTY,
            ],
        );
    }
}
