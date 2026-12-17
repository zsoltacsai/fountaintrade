<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

use FountainTrade\Channels\Contracts\ConnectionStatus;
use FountainTrade\Channels\Contracts\LinkStatus;
use FountainTrade\Channels\Jobs\DispatchOutbound;
use FountainTrade\Channels\Jobs\PublishProducts;
use FountainTrade\Channels\Models\Connection;
use FountainTrade\Channels\Models\OutboundItem;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use Illuminate\Support\Facades\DB;

final readonly class OutboundScheduler
{
    public function __construct(private ManagesTenantContext $tenants, private FeatureFlags $features) {}

    public function dispatchDue(): int
    {
        $dispatched = 0;

        $this->tenants->forEachTenant(function (string $tenantId) use (&$dispatched): void {
            if (! $this->features->active(OutboundDispatcher::FLAG)) {
                return;
            }

            $now = now();

            $due = DB::table('channels_outbound_items')
                ->where('tenant_id', (int) $tenantId)
                ->where(static function ($query) use ($now): void {
                    $query->where(static function ($dirty) use ($now): void {
                        $dirty->where('status', OutboundItem::DIRTY)->where('not_before', '<=', $now);
                    })->orWhere(static function ($stale) use ($now): void {
                        $stale->where('status', OutboundItem::SENDING)->where('claimed_until', '<', $now);
                    });
                })
                ->distinct()
                ->pluck('connection_id')
                ->all();

            $degraded = Connection::query()
                ->where('status', ConnectionStatus::Degraded->value)
                ->where(static fn ($query) => $query->whereNull('probe_at')->orWhere('probe_at', '<=', $now))
                ->pluck('id')
                ->all();

            foreach (array_unique([...$due, ...$degraded]) as $connectionId) {
                DispatchOutbound::dispatch((int) $tenantId, (int) $connectionId);
                $dispatched++;
            }

            if ($this->features->active(ProductPublisher::FLAG)) {
                $this->dispatchPublishing((int) $tenantId);
            }
        });

        return $dispatched;
    }

    private function dispatchPublishing(int $tenantId): void
    {
        $connectionIds = DB::table('channels_product_links')
            ->where('tenant_id', $tenantId)
            ->whereNotNull('publish_key')
            ->where('publish_attempts', '<', ProductPublisher::MAX_ATTEMPTS)
            ->where(static function ($query): void {
                $query->whereNull('publish_claimed_until')->orWhere('publish_claimed_until', '<=', now());
            })
            ->where(static function ($query): void {
                $query->where('status', LinkStatus::Publishing->value)->orWhere(static function ($updating): void {
                    $updating->where('status', LinkStatus::Linked->value)->whereNotNull('product_dirty_at');
                });
            })
            ->distinct()
            ->pluck('connection_id')
            ->all();

        foreach ($connectionIds as $connectionId) {
            PublishProducts::dispatch($tenantId, (int) $connectionId);
        }
    }
}
