<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use FountainTrade\Catalog\Contracts\ProductCatalog;
use FountainTrade\Channels\Contracts\ConnectionMode;
use FountainTrade\Channels\Contracts\ConnectionStatus;
use FountainTrade\Channels\Contracts\ConnectorFailure;
use FountainTrade\Channels\Contracts\ConnectorFailureReason;
use FountainTrade\Channels\Contracts\ConnectorRegistry;
use FountainTrade\Channels\Contracts\InvalidChannelOperation;
use FountainTrade\Channels\Contracts\LinkStatus;
use FountainTrade\Channels\Contracts\OutboundPrice;
use FountainTrade\Channels\Contracts\OutboundStock;
use FountainTrade\Channels\Contracts\PushResult;
use FountainTrade\Channels\Contracts\PushStatus;
use FountainTrade\Channels\Events\ConnectionChanged;
use FountainTrade\Channels\Events\SyncItemFailed;
use FountainTrade\Channels\Models\Connection;
use FountainTrade\Channels\Models\OutboundItem;
use FountainTrade\Channels\Models\ProductLink;
use FountainTrade\Core\Contracts\Money\Currency;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

final readonly class OutboundDispatcher
{
    public const string FLAG = 'channels.stock-sync';

    public const string PRICE_FLAG = 'channels.price-sync';

    private const string DROP = 'drop';

    public const int MAX_ATTEMPTS = 8;

    public const int BREAKER_THRESHOLD = 5;

    public const int MAX_BATCHES_PER_RUN = 20;

    private const int CLAIM_SECONDS = 120;

    private const int DEFAULT_THROTTLE = 60;

    private const int MAX_THROTTLE = 3600;

    private const array BACKOFF = [60, 300, 900, 3600, 10800, 21600, 43200, 86400];

    public function __construct(
        private ChannelsGate $gate,
        private ConnectorRegistry $registry,
        private ConnectorSessions $sessions,
        private OutboundQuantity $quantity,
        private ProductCatalog $catalog,
        private OutboundPriceCalculator $prices,
    ) {}

    public function run(int $connectionId): ?int
    {
        try {
            $this->gate->assert(self::FLAG);
        } catch (InvalidChannelOperation) {
            return null;
        }

        $connection = Connection::query()->find($connectionId);

        if ($connection === null || ! in_array($connection->status, [ConnectionStatus::Active, ConnectionStatus::Degraded], true)) {
            return null;
        }

        $wait = $this->waitSeconds($connection);

        if ($wait !== null) {
            return $wait;
        }

        if ($connection->status === ConnectionStatus::Degraded && ! $this->probe($connection)) {
            return $this->waitSeconds($connection->refresh()) ?? 60;
        }

        $capped = false;

        foreach ($this->kinds($connection) as $kind) {
            for ($batch = 0; $batch < self::MAX_BATCHES_PER_RUN; $batch++) {
                $outcome = $this->runBatch($connection->refresh(), $kind);

                if ($outcome === false) {
                    return $this->waitSeconds($connection->refresh()) ?? $this->nextDueIn($connection);
                }

                if ($outcome === null) {
                    continue 2;
                }
            }

            $capped = true;
        }

        return $capped ? 1 : $this->nextDueIn($connection);
    }

    /**
     * @return list<string>
     */
    private function kinds(Connection $connection): array
    {
        $kinds = [OutboundItem::KIND_STOCK];

        try {
            $this->gate->assert(self::PRICE_FLAG);

            if (OutboundSettingsData::of($connection, [])->priceSync) {
                $kinds[] = OutboundItem::KIND_PRICE;
            }
        } catch (InvalidChannelOperation) {
        }

        return $kinds;
    }

    private function waitSeconds(Connection $connection): ?int
    {
        $now = now();

        if ($connection->throttled_until !== null && $connection->throttled_until->isAfter($now)) {
            return max(1, (int) $now->diffInSeconds($connection->throttled_until, true) + 1);
        }

        if ($connection->status === ConnectionStatus::Degraded && $connection->probe_at !== null && $connection->probe_at->isAfter($now)) {
            return max(1, (int) $now->diffInSeconds($connection->probe_at, true) + 1);
        }

        return null;
    }

    private function nextDueIn(Connection $connection): ?int
    {
        $next = DB::table('channels_outbound_items')
            ->where('tenant_id', $connection->tenant_id)
            ->where('connection_id', $connection->id)
            ->where('status', OutboundItem::DIRTY)
            ->min('not_before');

        if ($next === null) {
            return null;
        }

        return max(1, (int) now()->diffInSeconds(CarbonImmutable::parse((string) $next), false));
    }

    private function probe(Connection $connection): bool
    {
        try {
            $session = $this->sessions->open($connection->id, [ConnectionStatus::Degraded]);
            $session->connector->verify($session->access);
        } catch (ConnectorFailure $failure) {
            if (in_array($failure->reason, [ConnectorFailureReason::Unauthorized, ConnectorFailureReason::Forbidden], true)) {
                $this->authFailed($connection);

                return false;
            }

            $this->scheduleProbe($connection);

            return false;
        } catch (InvalidChannelOperation) {
            $this->scheduleProbe($connection);

            return false;
        }

        Connection::query()->whereKey($connection->id)->where('status', ConnectionStatus::Degraded->value)->update([
            'status' => ConnectionStatus::Active->value,
            'outbound_failures' => 0,
            'degraded_since' => null,
            'probe_at' => null,
            'last_success_at' => now(),
        ]);

        $this->announce($connection->refresh(), 'recovered');

        return true;
    }

    private function scheduleProbe(Connection $connection): void
    {
        $age = $connection->degraded_since === null ? 0 : (int) $connection->degraded_since->diffInSeconds(now(), true);
        $interval = match (true) {
            $age < 600 => 300,
            $age < 2400 => 900,
            default => 3600,
        };

        Connection::query()->whereKey($connection->id)->update(['probe_at' => now()->addSeconds($interval)]);
    }

    private function runBatch(Connection $connection, string $kind): ?bool
    {
        $connector = $this->registry->get($connection->connector);
        $capabilities = $connector->capabilities();
        $live = $connection->mode === ConnectionMode::Live;
        $token = (string) Str::uuid();
        $items = $this->claim($connection, $capabilities->batchSize, $token, $kind);

        if ($items->isEmpty()) {
            return null;
        }

        $linkIds = $items->pluck('link_id')->all();
        $links = ProductLink::query()->withoutGlobalScopes()
            ->whereIn('id', $linkIds)
            ->where('tenant_id', $connection->tenant_id)
            ->where('connection_id', $connection->id)
            ->get()->keyBy('id');
        $foreign = ProductLink::query()->withoutGlobalScopes()
            ->whereIn('id', array_values(array_diff($linkIds, $links->keys()->all())))
            ->pluck('id')->flip();
        $usable = $links->filter(static fn (ProductLink $link): bool => in_array($link->status, [LinkStatus::Linked, LinkStatus::Excluded], true) && $link->external_id !== null);
        $prepared = $kind === OutboundItem::KIND_PRICE
            ? $this->preparePrices($connection, $items, $usable)
            : $this->prepareStock($connection, $items, $usable, $capabilities->integerStock);

        $send = [];

        foreach ($items as $item) {
            $link = $usable->get($item->link_id);
            $row = $prepared[$item->id] ?? self::DROP;

            if ($foreign->has($item->link_id)) {
                $this->fail($connection, $item, $token, 'link_mismatch');

                continue;
            }

            if ($link === null || $row === self::DROP) {
                $this->drop($item, $token);

                continue;
            }

            if (is_string($row)) {
                $this->fail($connection, $item, $token, $row);

                continue;
            }

            $synced = $kind === OutboundItem::KIND_PRICE ? $link->price_synced_hash : $link->stock_synced_hash;

            if ($row['hash'] === $synced) {
                $this->drop($item, $token);

                continue;
            }

            if (! $live) {
                $this->hold($item, $token, $row['value']);

                continue;
            }

            $send[(string) $link->external_id] = [$item, $link, $row['hash'], $row['payload']];
        }

        if ($send === []) {
            return true;
        }

        $key = 'channels-outbound:'.$connection->id;
        $settings = OutboundSettingsData::of($connection, []);

        if (RateLimiter::tooManyAttempts($key, $settings->rateLimitPerMinute)) {
            $this->release(array_map(static fn (array $row): OutboundItem => $row[0], array_values($send)), $token, RateLimiter::availableIn($key));

            return false;
        }

        RateLimiter::hit($key, 60);

        $payload = array_values(array_map(static fn (array $row): OutboundStock|OutboundPrice => $row[3], $send));

        try {
            $session = $this->sessions->open($connection->id, [ConnectionStatus::Active, ConnectionStatus::Degraded]);
            $result = $kind === OutboundItem::KIND_PRICE
                ? $session->connector->pushPrices($session->access, array_values(array_filter($payload, static fn (object $item): bool => $item instanceof OutboundPrice)))
                : $session->connector->pushStock($session->access, array_values(array_filter($payload, static fn (object $item): bool => $item instanceof OutboundStock)));
        } catch (ConnectorFailure $failure) {
            return $this->callFailed($connection, $send, $token, $failure);
        } catch (InvalidChannelOperation) {
            return $this->callFailed($connection, $send, $token, ConnectorFailure::of(ConnectorFailureReason::Unavailable));
        }

        $this->callSucceeded($connection);
        $this->applyResult($connection, $send, $token, $result, $kind);

        return true;
    }

    /**
     * @param  Collection<int, OutboundItem>  $items
     * @param  Collection<int, ProductLink>  $usable
     * @return array<int, array{value: string, hash: string, payload: OutboundStock}|string>
     */
    private function prepareStock(Connection $connection, Collection $items, Collection $usable, bool $integer): array
    {
        $quantities = $this->quantity->forProducts(
            $connection,
            array_values(array_unique($usable->where('status', LinkStatus::Linked)->pluck('product_id')->map(static fn (mixed $id): int => (int) $id)->all())),
            $integer,
        );
        $hasLocations = $this->quantity->locationIds($connection) !== [];
        $rows = [];

        foreach ($items as $item) {
            $link = $usable->get($item->link_id);

            if ($link === null) {
                $rows[$item->id] = self::DROP;

                continue;
            }

            $quantity = $link->status === LinkStatus::Excluded ? '0' : ($quantities[$link->product_id] ?? null);

            $rows[$item->id] = $quantity === null
                ? ($hasLocations ? 'quantity_unavailable' : 'no_locations')
                : ['value' => $quantity, 'hash' => sha1($quantity), 'payload' => new OutboundStock((string) $link->external_id, $quantity, $link->external_parent_id)];
        }

        return $rows;
    }

    /**
     * @param  Collection<int, OutboundItem>  $items
     * @param  Collection<int, ProductLink>  $usable
     * @return array<int, array{value: string, hash: string, payload: OutboundPrice}|string>
     */
    private function preparePrices(Connection $connection, Collection $items, Collection $usable): array
    {
        $products = $this->catalog->findMany(array_values(array_unique($usable->where('status', LinkStatus::Linked)->pluck('product_id')->map(static fn (mixed $id): int => (int) $id)->all())));
        $rows = [];

        foreach ($items as $item) {
            $link = $usable->get($item->link_id);

            if ($link === null || $link->status !== LinkStatus::Linked) {
                $rows[$item->id] = self::DROP;

                continue;
            }

            $price = $this->prices->calculate($connection, $link, $products[$link->product_id] ?? null);

            $rows[$item->id] = is_string($price)
                ? $price
                : ['value' => $this->display($price), 'hash' => $this->prices->hash($price), 'payload' => $price];
        }

        return $rows;
    }

    private function display(OutboundPrice $price): string
    {
        return (string) BigDecimal::ofUnscaledValue($price->amountMinor, Currency::of($price->currencyCode)->fractionDigits).' '.$price->currencyCode;
    }

    /**
     * @return Collection<int, OutboundItem>
     */
    private function claim(Connection $connection, int $limit, string $token, string $kind): Collection
    {
        $ids = DB::transaction(function () use ($connection, $limit, $token, $kind): array {
            $now = now();

            $ids = DB::table('channels_outbound_items')
                ->where('tenant_id', $connection->tenant_id)
                ->where('connection_id', $connection->id)
                ->where('kind', $kind)
                ->where(static function ($query) use ($now): void {
                    $query->where(static function ($due) use ($now): void {
                        $due->where('status', OutboundItem::DIRTY)->where('not_before', '<=', $now);
                    })->orWhere(static function ($stale) use ($now): void {
                        $stale->where('status', OutboundItem::SENDING)->where('claimed_until', '<', $now);
                    });
                })
                ->orderBy('id')
                ->limit($limit)
                ->lock('for update skip locked')
                ->pluck('id')
                ->all();

            if ($ids !== []) {
                DB::table('channels_outbound_items')->whereIn('id', $ids)->update([
                    'status' => OutboundItem::SENDING,
                    'claimed_by' => $token,
                    'claimed_until' => $now->copy()->addSeconds(self::CLAIM_SECONDS),
                    'last_attempt_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            return $ids;
        });

        return OutboundItem::query()->whereIn('id', $ids)->orderBy('id')->get();
    }

    private function guarded(OutboundItem $item, string $token): Builder
    {
        return DB::table('channels_outbound_items')
            ->where('id', $item->id)
            ->where('tenant_id', $item->tenant_id)
            ->where('claimed_by', $token)
            ->where('status', OutboundItem::SENDING);
    }

    private function drop(OutboundItem $item, string $token): void
    {
        $this->guarded($item, $token)->delete();
    }

    private function hold(OutboundItem $item, string $token, string $quantity): void
    {
        $this->guarded($item, $token)->update([
            'status' => OutboundItem::SHADOW,
            'computed_quantity' => $quantity,
            'computed_at' => now(),
            'claimed_by' => null,
            'claimed_until' => null,
            'updated_at' => now(),
        ]);
    }

    /**
     * @param  list<OutboundItem>  $items
     */
    private function release(array $items, string $token, int $delaySeconds): void
    {
        foreach ($items as $item) {
            $this->guarded($item, $token)->update([
                'status' => OutboundItem::DIRTY,
                'not_before' => now()->addSeconds(max(1, $delaySeconds)),
                'claimed_by' => null,
                'claimed_until' => null,
                'updated_at' => now(),
            ]);
        }
    }

    private function fail(Connection $connection, OutboundItem $item, string $token, string $code): void
    {
        $updated = $this->guarded($item, $token)->update([
            'status' => OutboundItem::FAILED,
            'last_error_code' => $code,
            'claimed_by' => null,
            'claimed_until' => null,
            'updated_at' => now(),
        ]);

        if ($updated > 0) {
            event(new SyncItemFailed($connection->tenant_id, $connection->id, $item->link_id, $item->kind, $code, now()->toImmutable()));
        }
    }

    private function retry(Connection $connection, OutboundItem $item, string $token, string $code): void
    {
        $attempts = $item->attempts + 1;

        if ($attempts >= self::MAX_ATTEMPTS) {
            $this->guarded($item, $token)->update(['attempts' => $attempts]);
            $this->fail($connection, $item, $token, $code);

            return;
        }

        $base = self::BACKOFF[$attempts - 1];
        $jitter = random_int(0, (int) ($base * 0.1));

        $this->guarded($item, $token)->update([
            'status' => OutboundItem::DIRTY,
            'attempts' => $attempts,
            'last_error_code' => $code,
            'not_before' => now()->addSeconds($base + $jitter),
            'claimed_by' => null,
            'claimed_until' => null,
            'updated_at' => now(),
        ]);
    }

    /**
     * @param  array<string, array{0: OutboundItem, 1: ProductLink, 2: string, 3: OutboundStock|OutboundPrice}>  $send
     */
    private function applyResult(Connection $connection, array $send, string $token, PushResult $result, string $kind): void
    {
        foreach ($send as $externalId => [$item, $link, $hash]) {
            $itemResult = $result->resultFor((string) $externalId);

            if ($itemResult === null) {
                $this->retry($connection, $item, $token, 'no_result');

                continue;
            }

            match ($itemResult->status) {
                PushStatus::Ok => $this->succeed($item, $link, $token, $hash, $kind),
                PushStatus::Retryable => $this->retry($connection, $item, $token, $itemResult->errorCode ?? 'retryable'),
                PushStatus::Rejected => $this->reject($connection, $item, $link, $token, $itemResult->errorCode ?? 'rejected'),
            };
        }
    }

    private function succeed(OutboundItem $item, ProductLink $link, string $token, string $hash, string $kind): void
    {
        DB::transaction(function () use ($item, $link, $token, $hash, $kind): void {
            ProductLink::query()->whereKey($link->id)->update($kind === OutboundItem::KIND_PRICE
                ? ['price_synced_hash' => $hash, 'price_synced_at' => now()]
                : ['stock_synced_hash' => $hash, 'stock_synced_at' => now(), 'warning' => null]);

            $this->guarded($item, $token)->delete();
        });
    }

    private function reject(Connection $connection, OutboundItem $item, ProductLink $link, string $token, string $code): void
    {
        if ($code === 'remote_missing') {
            ProductLink::query()->whereKey($link->id)->update(['status' => LinkStatus::Broken->value]);
        } elseif ($code === 'stock_not_managed') {
            ProductLink::query()->whereKey($link->id)->update(['warning' => 'stock_not_managed']);
        }

        $this->fail($connection, $item, $token, $code);
    }

    /**
     * @param  array<string, array{0: OutboundItem, 1: ProductLink, 2: string, 3: OutboundStock|OutboundPrice}>  $send
     */
    private function callFailed(Connection $connection, array $send, string $token, ConnectorFailure $failure): bool
    {
        $items = array_values(array_map(static fn (array $row): OutboundItem => $row[0], $send));

        if ($failure->reason === ConnectorFailureReason::RateLimited) {
            $delay = min(self::MAX_THROTTLE, max(1, $failure->retryAfterSeconds ?? self::DEFAULT_THROTTLE));
            Connection::query()->whereKey($connection->id)->update(['throttled_until' => now()->addSeconds($delay)]);
            $this->release($items, $token, $delay);

            return false;
        }

        if (in_array($failure->reason, [ConnectorFailureReason::Unauthorized, ConnectorFailureReason::Forbidden], true)) {
            $this->authFailed($connection);
            $this->release($items, $token, 1);

            return false;
        }

        $this->countFailure($connection);

        foreach ($items as $item) {
            $this->retry($connection, $item, $token, $failure->reason->value);
        }

        return $connection->refresh()->status === ConnectionStatus::Active;
    }

    private function callSucceeded(Connection $connection): void
    {
        Connection::query()->whereKey($connection->id)->update(['outbound_failures' => 0, 'last_success_at' => now()]);
    }

    private function countFailure(Connection $connection): void
    {
        Connection::query()->whereKey($connection->id)->update(['outbound_failures' => DB::raw('LEAST(outbound_failures + 1, 65000)')]);
        $fresh = $connection->refresh();

        if ($fresh->outbound_failures >= self::BREAKER_THRESHOLD && $fresh->status === ConnectionStatus::Active) {
            $fresh->forceFill([
                'status' => ConnectionStatus::Degraded,
                'degraded_since' => now(),
                'probe_at' => now()->addMinutes(5),
            ])->save();
            $this->announce($fresh, 'degraded');
        }
    }

    private function authFailed(Connection $connection): void
    {
        $changed = Connection::query()->whereKey($connection->id)
            ->whereIn('status', [ConnectionStatus::Active->value, ConnectionStatus::Degraded->value])
            ->update(['status' => ConnectionStatus::AuthFailed->value]);

        if ($changed > 0) {
            $this->announce($connection->refresh(), 'auth_failed');
        }
    }

    private function announce(Connection $connection, string $action): void
    {
        event(new ConnectionChanged(
            tenantId: $connection->tenant_id,
            connectionId: $connection->id,
            action: $action,
            connector: $connection->connector,
            status: $connection->status->value,
            mode: $connection->mode->value,
            reason: null,
            actorId: null,
            occurredAt: now()->toImmutable(),
        ));
    }
}
