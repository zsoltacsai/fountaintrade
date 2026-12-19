<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

use FountainTrade\Core\Contracts\Tenancy\TenantDataPurger;
use Illuminate\Support\Facades\DB;

final readonly class ChannelsDataPurger implements TenantDataPurger
{
    private const int CHUNK = 1000;

    private const array TABLES = [
        'channels_order_lines',
        'channels_orders',
        'channels_inbound_events',
        'channels_outbound_items',
        'channels_link_candidates',
        'channels_sync_cursors',
        'channels_sync_runs',
        'channels_publish_selections',
        'channels_product_links',
        'channels_pairings',
        'channels_connection_locations',
        'channels_connections',
    ];

    public function module(): string
    {
        return 'channels';
    }

    public function purge(int $tenantId): int
    {
        $removed = 0;

        foreach (self::TABLES as $table) {
            do {
                $deleted = DB::table($table)->where('tenant_id', $tenantId)->limit(self::CHUNK)->delete();
                $removed += $deleted;
            } while ($deleted > 0);
        }

        return $removed;
    }
}
