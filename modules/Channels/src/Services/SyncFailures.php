<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

use FountainTrade\Channels\Contracts\InvalidChannelOperation;
use FountainTrade\Channels\Events\ProductLinksChanged;
use FountainTrade\Channels\Models\Connection;
use FountainTrade\Channels\Models\OutboundItem;
use FountainTrade\Channels\Models\ProductLink;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

final readonly class SyncFailures
{
    public const string MANAGE = 'channels.sync.manage';

    public const int RETRY_ALL_LIMIT = 1000;

    public function __construct(
        private ChannelsGate $gate,
        private ProductLinks $links,
        private TenantContext $tenant,
    ) {}

    /**
     * @throws InvalidChannelOperation
     */
    public function retry(int $connectionId, int $itemId): int
    {
        $this->gate->authorize(SyncMonitor::FLAG, self::MANAGE);
        $this->connection($connectionId);

        $count = $this->requeue(OutboundItem::query()->where('connection_id', $connectionId)->whereKey($itemId)->where('status', OutboundItem::FAILED));

        if ($count === 0) {
            throw InvalidChannelOperation::because('item_not_found');
        }

        $this->announce($connectionId, 'retried', $count);

        return $count;
    }

    /**
     * @throws InvalidChannelOperation
     */
    public function retryAll(int $connectionId): int
    {
        $this->gate->authorize(SyncMonitor::FLAG, self::MANAGE);
        $this->connection($connectionId);

        $ids = OutboundItem::query()->where('connection_id', $connectionId)->where('status', OutboundItem::FAILED)->orderBy('id')->limit(self::RETRY_ALL_LIMIT)->pluck('id')->all();
        $count = $ids === [] ? 0 : $this->requeue(OutboundItem::query()->where('connection_id', $connectionId)->whereIn('id', $ids)->where('status', OutboundItem::FAILED));

        if ($count > 0) {
            $this->announce($connectionId, 'retried', $count);
        }

        return $count;
    }

    /**
     * @throws InvalidChannelOperation
     */
    public function exclude(int $connectionId, int $itemId): void
    {
        $this->gate->authorize(SyncMonitor::FLAG, self::MANAGE);
        $this->connection($connectionId);

        $item = OutboundItem::query()->where('connection_id', $connectionId)->whereKey($itemId)->first() ?? throw InvalidChannelOperation::because('item_not_found');
        $link = ProductLink::query()->where('connection_id', $connectionId)->find($item->link_id) ?? throw InvalidChannelOperation::because('link_not_found');

        $this->links->exclude($connectionId, $link->product_id);

        DB::table('channels_outbound_items')
            ->where('tenant_id', $item->tenant_id)
            ->where('connection_id', $connectionId)
            ->where('link_id', $link->id)
            ->where('status', OutboundItem::FAILED)
            ->delete();
    }

    private function connection(int $connectionId): Connection
    {
        return Connection::query()->find($connectionId) ?? throw InvalidChannelOperation::because('connection_not_found');
    }

    /**
     * @param  Builder<OutboundItem>  $query
     */
    private function requeue(Builder $query): int
    {
        return $query->update([
            'status' => OutboundItem::DIRTY,
            'attempts' => 0,
            'last_error_code' => null,
            'not_before' => now(),
            'dirty_at' => now(),
            'claimed_by' => null,
            'claimed_until' => null,
        ]);
    }

    private function announce(int $connectionId, string $action, int $count): void
    {
        event(new ProductLinksChanged(
            tenantId: (int) $this->tenant->currentTenantId(),
            connectionId: $connectionId,
            action: $action,
            count: $count,
            productId: null,
            actorId: Auth::id() === null ? null : (int) Auth::id(),
            occurredAt: now()->toImmutable(),
        ));
    }
}
