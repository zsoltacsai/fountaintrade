<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

use FountainTrade\Channels\Contracts\InvalidChannelOperation;
use FountainTrade\Channels\Models\Connection;
use FountainTrade\Channels\Models\InboundEvent;
use FountainTrade\Channels\Models\Order;
use FountainTrade\Channels\Models\OutboundItem;
use FountainTrade\Channels\Models\ProductLink;
use FountainTrade\Channels\Models\SyncRun;
use Illuminate\Support\Facades\DB;

final readonly class SyncMonitor
{
    public const string FLAG = 'channels.connections';

    public const string VIEW = 'channels.sync.view';

    public const int RUNS = 20;

    public const int MAX_PER_PAGE = 100;

    public function __construct(private ChannelsGate $gate, private UnlinkedProducts $unlinked) {}

    /**
     * @return array<string, mixed>
     *
     * @throws InvalidChannelOperation
     */
    public function overview(int $connectionId): array
    {
        $this->gate->authorize(self::FLAG, self::VIEW);

        $connection = Connection::query()->find($connectionId) ?? throw InvalidChannelOperation::because('connection_not_found');

        return [
            'connection' => [
                'id' => $connection->id,
                'name' => $connection->name,
                'status' => $connection->status->value,
                'mode' => $connection->mode->value,
                'degraded_since' => $connection->degraded_since?->toIso8601String(),
                'last_success_at' => $connection->last_success_at?->toIso8601String(),
                'throttled_until' => $connection->throttled_until?->toIso8601String(),
            ],
            'groups' => [
                OutboundItem::KIND_STOCK => $this->group($connection, OutboundItem::KIND_STOCK, 'stock_synced_at'),
                OutboundItem::KIND_PRICE => $this->group($connection, OutboundItem::KIND_PRICE, 'price_synced_at'),
            ],
            'unlinked_products' => $this->unlinked->count($connection->id),
            'last_webhook_at' => $this->iso(InboundEvent::query()->where('connection_id', $connection->id)->max('received_at')),
            'last_poll_at' => $this->iso(DB::table('channels_sync_cursors')->where('tenant_id', $connection->tenant_id)->where('connection_id', $connection->id)->where('stream', OrderPoller::STREAM)->value('updated_at')),
            'links' => ProductLink::query()->where('connection_id', $connection->id)->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status')->map(static fn (mixed $total): int => (int) $total)->all(),
            'orders' => Order::query()->where('connection_id', $connection->id)->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status')->map(static fn (mixed $total): int => (int) $total)->all(),
            'runs' => SyncRun::query()->where('connection_id', $connection->id)->orderByDesc('id')->limit(self::RUNS)->get()->map(static fn (SyncRun $run): array => [
                'id' => $run->id,
                'stream' => $run->stream,
                'trigger' => $run->trigger,
                'status' => $run->status,
                'started_at' => $run->started_at?->toIso8601String(),
                'finished_at' => $run->finished_at?->toIso8601String(),
                'items_total' => $run->items_total,
                'items_failed' => $run->items_failed,
                'error_code' => $run->error_code,
                'summary' => $run->summary,
            ])->all(),
        ];
    }

    /**
     * @return array{items: list<array<string, mixed>>, total: int, page: int, per_page: int}
     *
     * @throws InvalidChannelOperation
     */
    public function failures(int $connectionId, int $page = 1, int $perPage = 25): array
    {
        $this->gate->authorize(self::FLAG, self::VIEW);

        $connection = Connection::query()->find($connectionId) ?? throw InvalidChannelOperation::because('connection_not_found');
        $page = max(1, min(10_000, $page));
        $perPage = max(1, min(self::MAX_PER_PAGE, $perPage));
        $query = OutboundItem::query()->where('connection_id', $connection->id)->where('status', OutboundItem::FAILED);
        $total = (clone $query)->count();
        $items = $query->orderBy('id')->forPage($page, $perPage)->get();
        $links = ProductLink::query()->where('connection_id', $connection->id)->whereIn('id', $items->pluck('link_id')->all())->get()->keyBy('id');

        return [
            'items' => array_values($items->map(static fn (OutboundItem $item): array => [
                'id' => $item->id,
                'kind' => $item->kind,
                'product_id' => $links->get($item->link_id)?->product_id,
                'sku' => $links->get($item->link_id)?->external_sku,
                'external_id' => $links->get($item->link_id)?->external_id,
                'error_code' => $item->last_error_code,
                'attempts' => $item->attempts,
                'last_attempt_at' => $item->last_attempt_at?->toIso8601String(),
            ])->all()),
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function group(Connection $connection, string $kind, string $syncedColumn): array
    {
        $items = OutboundItem::query()->where('connection_id', $connection->id)->where('kind', $kind);
        $oldest = (clone $items)->whereIn('status', [OutboundItem::DIRTY, OutboundItem::SENDING])->min('dirty_at');

        return [
            'pending' => (clone $items)->whereIn('status', [OutboundItem::DIRTY, OutboundItem::SENDING])->count(),
            'failed' => (clone $items)->where('status', OutboundItem::FAILED)->count(),
            'shadow' => (clone $items)->where('status', OutboundItem::SHADOW)->count(),
            'oldest_pending_age_seconds' => $oldest === null ? null : max(0, (int) now()->diffInSeconds($oldest, true)),
            'last_success_at' => $this->iso(ProductLink::query()->where('connection_id', $connection->id)->max($syncedColumn)),
        ];
    }

    private function iso(mixed $value): ?string
    {
        return $value === null ? null : now()->parse((string) $value)->toIso8601String();
    }
}
