<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use FountainTrade\Catalog\Contracts\ProductCatalog;
use FountainTrade\Catalog\Contracts\ProductData;
use FountainTrade\Channels\Contracts\ConnectionMode;
use FountainTrade\Channels\Contracts\ConnectionStatus;
use FountainTrade\Channels\Contracts\ConnectorFailure;
use FountainTrade\Channels\Contracts\ConnectorFailureReason;
use FountainTrade\Channels\Contracts\FieldGroup;
use FountainTrade\Channels\Contracts\InvalidChannelOperation;
use FountainTrade\Channels\Contracts\LinkStatus;
use FountainTrade\Channels\Contracts\OutboundPrice;
use FountainTrade\Channels\Contracts\RemoteProduct;
use FountainTrade\Channels\Contracts\RemoteWebhook;
use FountainTrade\Channels\Events\ProductLinksChanged;
use FountainTrade\Channels\Jobs\ReconcileConnection;
use FountainTrade\Channels\Models\Connection;
use FountainTrade\Channels\Models\OutboundItem;
use FountainTrade\Channels\Models\ProductLink;
use FountainTrade\Channels\Models\SyncRun;
use FountainTrade\Channels\Notifications\NoticeSender;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

final readonly class Reconciler
{
    public const string STREAM = 'reconcile';

    public const int MAX_PAGES = 150;

    public const int HALT_PERCENT = 20;

    public const int STALE_RUN_MINUTES = 60;

    public function __construct(
        private ChannelsGate $gate,
        private ConnectorSessions $sessions,
        private OutboundQuantity $quantity,
        private OutboundPriceCalculator $prices,
        private ProductCatalog $catalog,
        private OutboundMarker $marker,
        private Webhooks $webhooks,
        private NoticeSender $notices,
        private FeatureFlags $features,
    ) {}

    /**
     * @throws InvalidChannelOperation
     */
    public function request(int $connectionId, bool $confirm): void
    {
        $this->gate->authorize(SyncMonitor::FLAG, SyncFailures::MANAGE);

        $connection = Connection::query()->find($connectionId) ?? throw InvalidChannelOperation::because('connection_not_found');

        if ($confirm && ! $this->halted($connection->id)) {
            throw InvalidChannelOperation::because('reconcile_not_halted');
        }

        ReconcileConnection::dispatch($connection->tenant_id, $connection->id, 'manual', $confirm);
    }

    /**
     * @throws InvalidChannelOperation
     */
    public function run(int $connectionId, string $trigger, bool $force = false): ?SyncRun
    {
        if (Auth::check()) {
            $this->gate->authorize(SyncMonitor::FLAG, SyncFailures::MANAGE);
        } else {
            $this->gate->assert(SyncMonitor::FLAG);
        }

        $connection = Connection::query()->find($connectionId) ?? throw InvalidChannelOperation::because('connection_not_found');

        if (! in_array($connection->status, [ConnectionStatus::Active, ConnectionStatus::Degraded], true)) {
            return null;
        }

        if ($connection->throttled_until !== null && $connection->throttled_until->isAfter(now())) {
            return null;
        }

        $run = $this->open($connection, $trigger);

        if ($run === null) {
            return null;
        }

        try {
            $session = $this->sessions->open($connection->id, [ConnectionStatus::Active, ConnectionStatus::Degraded]);
            $findings = $this->walk($connection, $session, $run);

            if ($findings === null) {
                return $this->finish($run, SyncRun::FAILED, 'catalog_too_large', []);
            }

            $summary = $this->summary($findings);
            $halted = ! $force && $findings->total > 0 && $findings->driftCount() * 100 > $findings->total * self::HALT_PERCENT;

            if ($halted) {
                $this->announce($connection, 'reconcile_halted', $findings->driftCount());
                $this->notices->send($connection->tenant_id, $connection->id, 'reconcile_halted', ['name' => $connection->name, 'percent' => (string) self::HALT_PERCENT]);
                $summary['halted'] = 1;
            } else {
                $this->apply($connection, $findings);
            }

            $summary += $this->repairWebhooks($connection, $session);

            return $this->finish($run, $halted ? SyncRun::READY : SyncRun::CLOSED, null, $summary, $findings->items);
        } catch (ConnectorFailure $failure) {
            $this->throttle($connection, $failure);

            return $this->finish($run, SyncRun::FAILED, $failure->reason->value, []);
        } catch (InvalidChannelOperation $exception) {
            return $this->finish($run, SyncRun::FAILED, $exception->reason, []);
        }
    }

    public function halted(int $connectionId): bool
    {
        $latest = SyncRun::query()
            ->where('connection_id', $connectionId)
            ->where('stream', self::STREAM)
            ->orderByDesc('id')
            ->first();

        return $latest !== null && $latest->status === SyncRun::READY && ($latest->summary['halted'] ?? 0) === 1;
    }

    private function throttle(Connection $connection, ConnectorFailure $failure): void
    {
        if ($failure->reason !== ConnectorFailureReason::RateLimited) {
            return;
        }

        $delay = max(30, min($failure->retryAfterSeconds ?? 60, 3600));
        Connection::query()->whereKey($connection->id)->update(['throttled_until' => now()->addSeconds($delay)]);
    }

    private function open(Connection $connection, string $trigger): ?SyncRun
    {
        return DB::transaction(function () use ($connection, $trigger): ?SyncRun {
            Connection::query()->whereKey($connection->id)->lockForUpdate()->first();

            SyncRun::query()
                ->where('connection_id', $connection->id)
                ->where('stream', self::STREAM)
                ->where('status', SyncRun::RUNNING)
                ->where('started_at', '<', now()->subMinutes(self::STALE_RUN_MINUTES))
                ->update(['status' => SyncRun::FAILED, 'error_code' => 'abandoned', 'finished_at' => now()]);

            if (SyncRun::query()->where('connection_id', $connection->id)->where('stream', self::STREAM)->where('status', SyncRun::RUNNING)->exists()) {
                return null;
            }

            return SyncRun::query()->create([
                'connection_id' => $connection->id,
                'stream' => self::STREAM,
                'trigger' => $trigger,
                'status' => SyncRun::RUNNING,
                'started_at' => now(),
                'created_by' => Auth::id() === null ? null : (int) Auth::id(),
            ]);
        });
    }

    /**
     * @throws ConnectorFailure
     */
    private function walk(Connection $connection, ConnectorSession $session, SyncRun $run): ?ReconcileFindings
    {
        $capabilities = $session->connector->capabilities();
        $live = $connection->mode === ConnectionMode::Live;
        $stock = $live && $capabilities->supports(FieldGroup::Stock) && $this->features->active(OutboundDispatcher::FLAG);
        $price = $live && $capabilities->supports(FieldGroup::Price) && $this->features->active(OutboundDispatcher::PRICE_FLAG)
            && OutboundSettingsData::of($connection, [])->priceSync
            && OutboundSettingsData::of($connection, [])->priceSource === OutboundSettingsData::SOURCE_VENDOLUM;
        $findings = new ReconcileFindings;
        $findings->total = ProductLink::query()->where('connection_id', $connection->id)->where('status', LinkStatus::Linked->value)->whereNotNull('external_id')->count();
        $cursor = null;

        for ($page = 0; $page < self::MAX_PAGES; $page++) {
            $result = $session->connector->listProducts($session->access, $cursor, max(1, $capabilities->batchSize));
            $findings->items += count($result->items);
            $this->inspect($connection, $result->items, $findings, $stock, $price, $capabilities->integerStock);
            $cursor = $result->nextCursor;

            if ($cursor === null) {
                $this->missing($connection, $findings);

                return $findings;
            }
        }

        return null;
    }

    /**
     * @param  list<RemoteProduct>  $items
     */
    private function inspect(Connection $connection, array $items, ReconcileFindings $findings, bool $stock, bool $price, bool $integer): void
    {
        $links = ProductLink::query()->withoutGlobalScopes()
            ->where('tenant_id', $connection->tenant_id)
            ->where('connection_id', $connection->id)
            ->whereIn('external_id', array_map(static fn (RemoteProduct $item): string => $item->externalId, $items))
            ->whereIn('status', [LinkStatus::Linked->value, LinkStatus::Broken->value])
            ->get()
            ->keyBy('external_id');

        if ($links->isEmpty()) {
            return;
        }

        $productIds = array_values(array_unique($links->pluck('product_id')->map(static fn (mixed $id): int => (int) $id)->all()));
        $expected = $this->quantity->forProducts($connection, $productIds, $integer);
        $catalogProducts = $price ? $this->catalog->findMany($productIds) : [];

        foreach ($items as $remote) {
            $link = $links->get($remote->externalId);

            if (! $link instanceof ProductLink) {
                continue;
            }

            $findings->found[$link->id] = true;

            if ($link->status === LinkStatus::Broken) {
                $findings->restored[$link->id] = true;

                continue;
            }

            if ($remote->sku !== null && $remote->sku !== $link->external_sku) {
                $findings->skuChanged[$link->id] = $remote->sku;
                $findings->drift[$link->id] = true;
            }

            $this->inspectStock($link, $remote, $expected[$link->product_id] ?? null, $findings, $stock, $integer);

            if ($price) {
                $this->inspectPrice($connection, $link, $remote, $catalogProducts[$link->product_id] ?? null, $findings);
            }
        }
    }

    private function inspectStock(ProductLink $link, RemoteProduct $remote, ?string $expected, ReconcileFindings $findings, bool $enabled, bool $integer): void
    {
        if (! $enabled || $expected === null) {
            return;
        }

        if ($link->stock_synced_hash !== sha1($expected)) {
            $findings->stockMark[$link->id] = true;
        }

        if ($link->stock_synced_hash === null || ! $remote->stockManaged || $remote->stockQuantity === null) {
            return;
        }

        if ($this->quantityHash($remote->stockQuantity, $integer) !== $link->stock_synced_hash) {
            $findings->stockMark[$link->id] = true;
            $findings->stockDrift[$link->id] = true;
            $findings->drift[$link->id] = true;
        }
    }

    private function inspectPrice(Connection $connection, ProductLink $link, RemoteProduct $remote, ?ProductData $product, ReconcileFindings $findings): void
    {
        $calculated = $this->prices->calculate($connection, $link, $product);

        if (! $calculated instanceof OutboundPrice) {
            return;
        }

        if ($link->price_synced_hash !== $this->prices->hash($calculated)) {
            $findings->priceMark[$link->id] = true;
        }

        if ($link->price_synced_hash === null || $remote->priceMinor === null) {
            return;
        }

        $remotePrice = new OutboundPrice($calculated->externalId, $remote->priceMinor, $calculated->currencyCode, $calculated->basis, $calculated->externalParentId);

        if ($this->prices->hash($remotePrice) !== $link->price_synced_hash) {
            $findings->priceMark[$link->id] = true;
            $findings->priceDrift[$link->id] = true;
            $findings->drift[$link->id] = true;
        }
    }

    private function missing(Connection $connection, ReconcileFindings $findings): void
    {
        ProductLink::query()->withoutGlobalScopes()
            ->where('tenant_id', $connection->tenant_id)
            ->where('connection_id', $connection->id)
            ->where('status', LinkStatus::Linked->value)
            ->whereNotNull('external_id')
            ->orderBy('id')
            ->select(['id'])
            ->chunkById(1000, function ($links) use ($findings): void {
                foreach ($links as $link) {
                    if (! isset($findings->found[$link->id])) {
                        $findings->missing[$link->id] = true;
                        $findings->drift[$link->id] = true;
                    }
                }
            });
    }

    private function apply(Connection $connection, ReconcileFindings $findings): void
    {
        $scope = static fn () => ProductLink::query()->withoutGlobalScopes()->where('tenant_id', $connection->tenant_id)->where('connection_id', $connection->id);

        foreach (array_chunk(array_keys($findings->missing), 500) as $ids) {
            $scope()->whereIn('id', $ids)->where('status', LinkStatus::Linked->value)->update(['status' => LinkStatus::Broken->value, 'warning' => 'remote_missing', 'updated_at' => now()]);
        }

        foreach (array_chunk(array_keys($findings->restored), 500) as $ids) {
            $scope()->whereIn('id', $ids)->where('status', LinkStatus::Broken->value)->update(['status' => LinkStatus::Linked->value, 'warning' => null, 'updated_at' => now()]);
        }

        foreach ($findings->skuChanged as $linkId => $sku) {
            $scope()->whereKey($linkId)->update(['external_sku' => $sku, 'updated_at' => now()]);
        }

        foreach (array_chunk(array_keys($findings->stockDrift), 500) as $ids) {
            $scope()->whereIn('id', $ids)->update(['stock_synced_hash' => null, 'updated_at' => now()]);
        }

        foreach (array_chunk(array_keys($findings->priceDrift), 500) as $ids) {
            $scope()->whereIn('id', $ids)->update(['price_synced_hash' => null, 'updated_at' => now()]);
        }

        foreach (array_chunk(array_keys($findings->stockMark), 500) as $ids) {
            $this->marker->markLinks($connection->tenant_id, $ids, OutboundItem::KIND_STOCK);
        }

        foreach (array_chunk(array_keys($findings->priceMark), 500) as $ids) {
            $this->marker->markLinks($connection->tenant_id, $ids, OutboundItem::KIND_PRICE);
        }

        $this->announce($connection, 'drift_corrected', count($findings->stockDrift) + count($findings->priceDrift));
        $this->announce($connection, 'sku_changed', count($findings->skuChanged));
        $this->announce($connection, 'remote_missing', count($findings->missing));
        $this->announce($connection, 'restored', count($findings->restored));
    }

    /**
     * @return array<string, int>
     */
    private function repairWebhooks(Connection $connection, ConnectorSession $session): array
    {
        if (! $this->features->active(Webhooks::FLAG) || ! $session->connector->capabilities()->supportsWebhooks || $connection->webhook_key_hash === null) {
            return [];
        }

        $webhooks = $connection->settings['webhooks'] ?? [];
        $ids = is_array($webhooks) && is_array($webhooks['ids'] ?? null) ? $webhooks['ids'] : [];
        $stored = array_values(array_filter(array_map(static fn (mixed $id): string => is_scalar($id) ? (string) $id : '', $ids), static fn (string $id): bool => $id !== ''));

        try {
            $remote = collect($session->connector->listWebhooks($session->access))->keyBy(static fn (RemoteWebhook $hook): string => $hook->externalId);
        } catch (ConnectorFailure $failure) {
            $this->throttle($connection, $failure);

            return ['webhook_check_failed' => 1];
        }

        $prefix = url('/api/channels/v1/hooks/');
        $healthy = $stored !== [];

        foreach ($stored as $id) {
            $hook = $remote->get($id);

            if (! $hook instanceof RemoteWebhook || ! $hook->active || $hook->deliveryUrl === null || ! str_starts_with($hook->deliveryUrl, $prefix)) {
                $healthy = false;
            }
        }

        if ($healthy) {
            return ['webhooks_ok' => 1];
        }

        $repaired = $this->webhooks->repair($connection->id);
        $this->announce($connection, $repaired ? 'webhooks_repaired' : 'webhooks_repair_failed', 1);

        return [$repaired ? 'webhooks_repaired' : 'webhooks_repair_failed' => 1];
    }

    /**
     * @return array<string, int>
     */
    private function summary(ReconcileFindings $findings): array
    {
        return [
            'links_total' => $findings->total,
            'drift' => $findings->driftCount(),
            'stock_drift' => count($findings->stockDrift),
            'price_drift' => count($findings->priceDrift),
            'sku_changed' => count($findings->skuChanged),
            'missing' => count($findings->missing),
            'restored' => count($findings->restored),
            'stock_marked' => count($findings->stockMark),
            'price_marked' => count($findings->priceMark),
        ];
    }

    /**
     * @param  array<string, int>  $summary
     */
    private function finish(SyncRun $run, string $status, ?string $error, array $summary, int $items = 0): SyncRun
    {
        $drift = $summary['drift'] ?? 0;

        $run->forceFill([
            'status' => $status,
            'error_code' => $error,
            'finished_at' => now(),
            'items_total' => $items,
            'items_ok' => max(0, $items - $drift),
            'items_failed' => $drift,
            'summary' => $summary,
        ])->save();

        return $run;
    }

    private function announce(Connection $connection, string $action, int $count): void
    {
        if ($count === 0 && $action !== 'reconcile_halted') {
            return;
        }

        event(new ProductLinksChanged(
            tenantId: $connection->tenant_id,
            connectionId: $connection->id,
            action: $action,
            count: $count,
            productId: null,
            actorId: Auth::id() === null ? null : (int) Auth::id(),
            occurredAt: CarbonImmutable::now(),
        ));
    }

    private function quantityHash(string $quantity, bool $integer): string
    {
        try {
            $value = BigDecimal::of($quantity);
        } catch (MathException) {
            return '';
        }

        if ($integer) {
            return sha1((string) $value->toScale(0, RoundingMode::Down));
        }

        $text = (string) $value->toScale(3, RoundingMode::Down);

        return sha1(str_contains($text, '.') ? rtrim(rtrim($text, '0'), '.') : $text);
    }
}
