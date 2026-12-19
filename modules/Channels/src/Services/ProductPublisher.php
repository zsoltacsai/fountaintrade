<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

use Carbon\CarbonImmutable;
use FountainTrade\Catalog\Contracts\ProductCatalog;
use FountainTrade\Catalog\Contracts\ProductData;
use FountainTrade\Catalog\Contracts\ProductImageSize;
use FountainTrade\Catalog\Contracts\ProductImageSource;
use FountainTrade\Channels\Contracts\ConnectionMode;
use FountainTrade\Channels\Contracts\ConnectionStatus;
use FountainTrade\Channels\Contracts\ConnectorFailure;
use FountainTrade\Channels\Contracts\ConnectorFailureReason;
use FountainTrade\Channels\Contracts\ConnectorRegistry;
use FountainTrade\Channels\Contracts\FieldGroup;
use FountainTrade\Channels\Contracts\InvalidChannelOperation;
use FountainTrade\Channels\Contracts\LinkStatus;
use FountainTrade\Channels\Contracts\OutboundImage;
use FountainTrade\Channels\Contracts\OutboundPrice;
use FountainTrade\Channels\Contracts\OutboundProduct;
use FountainTrade\Channels\Contracts\PushItemResult;
use FountainTrade\Channels\Contracts\PushResult;
use FountainTrade\Channels\Contracts\PushStatus;
use FountainTrade\Channels\Events\ProductLinksChanged;
use FountainTrade\Channels\Events\SyncItemFailed;
use FountainTrade\Channels\Jobs\PublishProducts;
use FountainTrade\Channels\Models\Connection;
use FountainTrade\Channels\Models\ProductLink;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

final readonly class ProductPublisher
{
    public const string FLAG = 'channels.product-publish';

    public const int MAX_PER_REQUEST = 100;

    public const int MAX_ATTEMPTS = 8;

    public const int MAX_SEARCH_LENGTH = 100;

    private const int CLAIM_SECONDS = 300;

    private const int SEARCH_PRODUCTS = 50;

    private const int DEFAULT_THROTTLE = 60;

    private const int MAX_THROTTLE = 3600;

    private const array BACKOFF = [60, 300, 900, 3600, 10800, 21600, 43200, 86400];

    private const array CONFLICT_CODES = ['sku_taken', 'sku_ambiguous', 'sku_missing', 'publish_key_conflict', 'image_rejected'];

    public function __construct(
        private ChannelsGate $gate,
        private ConnectorRegistry $registry,
        private ConnectorSessions $sessions,
        private ProductCatalog $catalog,
        private Container $container,
        private OutboundQuantity $quantity,
        private OutboundPriceCalculator $prices,
        private TenantContext $tenantContext,
    ) {}

    /**
     * @return list<array{id: int, sku: string, name: string}>
     */
    public function candidates(int $connectionId, string $term): array
    {
        $this->gate->authorize(self::FLAG, ProductLinks::MANAGE);
        $connection = $this->connection($connectionId);

        $term = trim($term);

        if ($term === '' || mb_strlen($term) > self::MAX_SEARCH_LENGTH) {
            throw InvalidChannelOperation::because('invalid_filter');
        }

        $products = array_values(array_filter(
            $this->catalog->search($term, self::SEARCH_PRODUCTS),
            static fn (ProductData $product): bool => $product->active && ! $product->archived,
        ));
        $linked = ProductLink::query()
            ->where('tenant_id', $connection->tenant_id)
            ->where('connection_id', $connectionId)
            ->whereIn('product_id', array_map(static fn (ProductData $product): int => $product->id, $products))
            ->pluck('product_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->flip();

        return array_values(array_map(
            static fn (ProductData $product): array => ['id' => $product->id, 'sku' => $product->sku, 'name' => $product->name],
            array_filter($products, static fn (ProductData $product): bool => ! $linked->has($product->id)),
        ));
    }

    /**
     * @param  list<int>  $productIds
     */
    public function request(int $connectionId, array $productIds): PublishRequestResult
    {
        $this->gate->authorize(self::FLAG, ProductLinks::MANAGE);

        return $this->enqueue($this->connection($connectionId), $productIds);
    }

    /**
     * @param  list<int>  $productIds
     */
    public function requestAutomatic(int $connectionId, array $productIds): PublishRequestResult
    {
        $this->gate->assert(self::FLAG);

        return $this->enqueue($this->connection($connectionId), $productIds);
    }

    /**
     * @param  list<int>  $productIds
     */
    private function enqueue(Connection $connection, array $productIds): PublishRequestResult
    {
        if (! in_array($connection->status, [ConnectionStatus::Active, ConnectionStatus::Paused, ConnectionStatus::Degraded], true)) {
            throw InvalidChannelOperation::because('invalid_transition');
        }

        $capabilities = $this->registry->get($connection->connector)->capabilities();

        if (! $capabilities->supports(FieldGroup::Product) || ! $capabilities->storesMetadata) {
            throw InvalidChannelOperation::because('publish_unsupported');
        }

        $ids = array_values(array_unique(array_filter(array_map('intval', $productIds), static fn (int $id): bool => $id > 0)));

        if ($ids === [] || count($ids) > self::MAX_PER_REQUEST) {
            throw InvalidChannelOperation::because('invalid_selection');
        }

        $products = $this->catalog->findMany($ids);
        $result = new PublishRequestResult;

        foreach ($ids as $id) {
            $product = $products[$id] ?? null;

            if ($product === null) {
                $result = $result->with('notFound');
            } elseif ($product->archived || ! $product->active) {
                $result = $result->with('skipped');
            } else {
                $result = $result->with($this->reserve($connection, $product));
            }
        }

        if ($result->reserved + $result->refreshed + $result->conflicts > 0) {
            $this->announce($connection, $result->reserved + $result->refreshed + $result->conflicts);
        }

        if ($result->reserved + $result->refreshed > 0) {
            PublishProducts::dispatch($connection->tenant_id, $connection->id);
        }

        return $result;
    }

    public function run(int $connectionId, ?int $tenantId = null): ?int
    {
        $contextTenant = $this->tenantContext->currentTenantId();

        if ($contextTenant === null || $contextTenant === '' || ($tenantId !== null && (string) $tenantId !== $contextTenant)) {
            return null;
        }

        try {
            $this->gate->assert(self::FLAG);
        } catch (InvalidChannelOperation) {
            return null;
        }

        $connection = Connection::query()->where('tenant_id', (int) $contextTenant)->whereKey($connectionId)->first();

        if ($connection === null || ($tenantId !== null && $connection->tenant_id !== $tenantId) || ! in_array($connection->status, [ConnectionStatus::Active, ConnectionStatus::Degraded], true) || $connection->mode !== ConnectionMode::Live) {
            return null;
        }

        $now = now();

        if ($connection->throttled_until !== null && $connection->throttled_until->isAfter($now)) {
            return max(1, (int) $now->diffInSeconds($connection->throttled_until, true) + 1);
        }

        if ($connection->status === ConnectionStatus::Degraded) {
            return 300;
        }

        $capabilities = $this->registry->get($connection->connector)->capabilities();
        $links = $this->claim($connection, $capabilities->batchSize);

        if ($links->isEmpty()) {
            return $this->nextDueIn($connection);
        }

        $products = $this->catalog->findMany(array_values($links->pluck('product_id')->map(static fn (mixed $id): int => (int) $id)->all()));
        $stock = $this->quantity->forProducts($connection, array_values(array_unique($links->pluck('product_id')->map(static fn (mixed $id): int => (int) $id)->all())), $capabilities->integerStock);
        $send = [];

        foreach ($links as $link) {
            $product = $products[$link->product_id] ?? null;

            if ($product !== null && $product->tenantId !== $connection->tenant_id) {
                $this->conflict($connection, $link, 'product_mismatch');

                continue;
            }

            if ($product === null || $product->archived || ! $product->active) {
                $this->release($link);

                continue;
            }

            if (trim($product->sku) === '') {
                $this->conflict($connection, $link, 'sku_missing');

                continue;
            }

            $price = $this->prices->calculate($connection, $link, $product);
            $outbound = new OutboundProduct(
                (string) $link->publish_key,
                $link->external_id,
                $product->sku,
                $product->name,
                $product->description,
                $price instanceof OutboundPrice ? $price->amountMinor : null,
                $price instanceof OutboundPrice ? $price->currencyCode : (string) ($connection->store_currency ?? ''),
                $stock[$link->product_id] ?? null,
                image: $this->imageFor($link, $product),
            );
            $send[(string) $link->publish_key] = [$link, $outbound, $price instanceof OutboundPrice ? $this->prices->hash($price) : null, $stock[$link->product_id] ?? null];
        }

        if ($send === []) {
            return $this->nextDueIn($connection);
        }

        $payload = array_values(array_map(static fn (array $row): OutboundProduct => $row[1], $send));

        try {
            $session = $this->sessions->open($connection->id, [ConnectionStatus::Active]);
            $result = $session->connector->upsertProducts($session->access, $payload);
        } catch (ConnectorFailure $failure) {
            return $this->callFailed($connection, $send, $failure);
        } catch (InvalidChannelOperation) {
            return $this->callFailed($connection, $send, ConnectorFailure::of(ConnectorFailureReason::Unavailable));
        }

        $this->apply($connection, $send, $result);

        return 1;
    }

    private function imageFor(ProductLink $link, ProductData $product): ?OutboundImage
    {
        if ($link->external_id !== null || ! $product->hasImage) {
            return null;
        }

        try {
            $url = $this->container->make(ProductImageSource::class)->temporaryUrl($product->id, ProductImageSize::Original);
        } catch (Throwable $exception) {
            Log::warning('channels.publish.image_skipped', [
                'connection_id' => $link->connection_id,
                'product_id' => $product->id,
                'reason' => $exception::class,
            ]);

            return null;
        }

        return $url === null ? null : new OutboundImage($url->url, $url->expiresAt, $url->version, $url->mimeType);
    }

    private function reserve(Connection $connection, ProductData $product): string
    {
        return DB::transaction(function () use ($connection, $product): string {
            $existing = ProductLink::query()->lockForUpdate()
                ->where('tenant_id', $connection->tenant_id)
                ->where('connection_id', $connection->id)
                ->where('product_id', $product->id)
                ->first();

            if ($existing === null) {
                if (trim($product->sku) === '') {
                    $this->insert($connection, $product, null, LinkStatus::Conflict, 'sku_missing');

                    return 'conflicts';
                }

                return $this->insert($connection, $product, (string) Str::uuid(), LinkStatus::Publishing, null) ? 'reserved' : 'already';
            }

            return match ($existing->status) {
                LinkStatus::Publishing => $this->retryReserved($existing),
                LinkStatus::Conflict => $existing->external_id === null ? $this->restart($existing, $product) : 'already',
                LinkStatus::Linked => $existing->publish_key !== null && $existing->external_id !== null ? $this->markDirty($existing) : 'already',
                default => 'already',
            };
        });
    }

    private function insert(Connection $connection, ProductData $product, ?string $key, LinkStatus $status, ?string $warning): bool
    {
        return ProductLink::query()->insertOrIgnore([
            'tenant_id' => $connection->tenant_id,
            'connection_id' => $connection->id,
            'product_id' => $product->id,
            'external_id' => null,
            'status' => $status->value,
            'matched_by' => 'publish',
            'publish_key' => $key,
            'publish_attempts' => 0,
            'warning' => $warning,
            'created_by' => Auth::id() === null ? null : (int) Auth::id(),
            'created_at' => now(),
            'updated_at' => now(),
        ]) === 1;
    }

    private function retryReserved(ProductLink $link): string
    {
        if ($link->publish_attempts < self::MAX_ATTEMPTS && $link->warning !== 'publish_failed') {
            return 'already';
        }

        $link->forceFill(['publish_attempts' => 0, 'publish_claimed_until' => null, 'warning' => null])->save();

        return 'reserved';
    }

    private function restart(ProductLink $link, ProductData $product): string
    {
        if (trim($product->sku) === '') {
            return 'conflicts';
        }

        $link->forceFill([
            'status' => LinkStatus::Publishing,
            'publish_key' => $link->publish_key ?? (string) Str::uuid(),
            'publish_attempts' => 0,
            'publish_claimed_until' => null,
            'warning' => null,
        ])->save();

        return 'reserved';
    }

    private function markDirty(ProductLink $link): string
    {
        $link->forceFill(['product_dirty_at' => now(), 'warning' => null])->save();

        return 'refreshed';
    }

    /**
     * @return Collection<int, ProductLink>
     */
    private function claim(Connection $connection, int $limit): Collection
    {
        $ids = DB::transaction(function () use ($connection, $limit): array {
            $now = now();

            $ids = DB::table('channels_product_links')
                ->where('tenant_id', $connection->tenant_id)
                ->where('connection_id', $connection->id)
                ->whereNotNull('publish_key')
                ->where(static function ($query) use ($now): void {
                    $query->whereNull('publish_claimed_until')->orWhere('publish_claimed_until', '<', $now);
                })
                ->where(static function ($query): void {
                    $query->where(static function ($creating): void {
                        $creating->where('status', LinkStatus::Publishing->value)->where('publish_attempts', '<', self::MAX_ATTEMPTS);
                    })->orWhere(static function ($updating): void {
                        $updating->where('status', LinkStatus::Linked->value)->whereNotNull('product_dirty_at')->whereNotNull('external_id');
                    });
                })
                ->orderBy('id')
                ->limit($limit)
                ->lock('for update skip locked')
                ->pluck('id')
                ->all();

            if ($ids !== []) {
                DB::table('channels_product_links')->whereIn('id', $ids)->update([
                    'publish_claimed_until' => $now->copy()->addSeconds(self::CLAIM_SECONDS),
                    'updated_at' => $now,
                ]);
            }

            return $ids;
        });

        return ProductLink::query()->where('tenant_id', $connection->tenant_id)->where('connection_id', $connection->id)->whereIn('id', $ids)->orderBy('id')->get();
    }

    private function nextDueIn(Connection $connection): ?int
    {
        $next = DB::table('channels_product_links')
            ->where('tenant_id', $connection->tenant_id)
            ->where('connection_id', $connection->id)
            ->whereNotNull('publish_key')
            ->where('publish_attempts', '<', self::MAX_ATTEMPTS)
            ->where(static function ($query): void {
                $query->where('status', LinkStatus::Publishing->value)->orWhere(static function ($updating): void {
                    $updating->where('status', LinkStatus::Linked->value)->whereNotNull('product_dirty_at');
                });
            })
            ->min('publish_claimed_until');

        if ($next === null) {
            return null;
        }

        return max(1, (int) now()->diffInSeconds(CarbonImmutable::parse((string) $next), false));
    }

    /**
     * @return Builder<ProductLink>
     */
    private function row(ProductLink $link): Builder
    {
        return ProductLink::query()->where('tenant_id', $link->tenant_id)->where('connection_id', $link->connection_id)->whereKey($link->id);
    }

    private function release(ProductLink $link): void
    {
        $this->row($link)->update(['status' => LinkStatus::Excluded->value, 'publish_claimed_until' => null, 'product_dirty_at' => null, 'updated_at' => now()]);
    }

    private function conflict(Connection $connection, ProductLink $link, string $code): void
    {
        $this->row($link)->update([
            'status' => LinkStatus::Conflict->value,
            'warning' => $code,
            'publish_claimed_until' => null,
            'product_dirty_at' => null,
            'updated_at' => now(),
        ]);

        $this->failed($connection, $link, $code);
    }

    private function failed(Connection $connection, ProductLink $link, string $code): void
    {
        event(new SyncItemFailed($connection->tenant_id, $connection->id, $link->id, 'product', $code, now()->toImmutable()));
    }

    /**
     * @param  array<string, array{0: ProductLink, 1: OutboundProduct, 2: string|null, 3: string|null}>  $send
     */
    private function callFailed(Connection $connection, array $send, ConnectorFailure $failure): int
    {
        if ($failure->reason === ConnectorFailureReason::RateLimited) {
            $delay = min(self::MAX_THROTTLE, max(1, $failure->retryAfterSeconds ?? self::DEFAULT_THROTTLE));
            Connection::query()->where('tenant_id', $connection->tenant_id)->whereKey($connection->id)->update(['throttled_until' => now()->addSeconds($delay)]);

            foreach ($send as [$link]) {
                $this->row($link)->update(['publish_claimed_until' => now()->addSeconds($delay)]);
            }

            return $delay;
        }

        if (in_array($failure->reason, [ConnectorFailureReason::Unauthorized, ConnectorFailureReason::Forbidden], true)) {
            foreach ($send as [$link]) {
                $this->row($link)->update(['publish_claimed_until' => now()->addSeconds(self::CLAIM_SECONDS)]);
            }

            return self::CLAIM_SECONDS;
        }

        foreach ($send as [$link]) {
            $this->retry($connection, $link, $failure->reason->value);
        }

        return 1;
    }

    private function retry(Connection $connection, ProductLink $link, string $code): void
    {
        $attempts = $link->publish_attempts + 1;

        if ($attempts >= self::MAX_ATTEMPTS) {
            $this->row($link)->update([
                'publish_attempts' => $attempts,
                'publish_claimed_until' => null,
                'warning' => 'publish_failed',
                'updated_at' => now(),
            ]);
            $this->failed($connection, $link, 'publish_failed');

            return;
        }

        $base = self::BACKOFF[$attempts - 1];

        $this->row($link)->update([
            'publish_attempts' => $attempts,
            'publish_claimed_until' => now()->addSeconds($base + random_int(0, (int) ($base * 0.1))),
            'updated_at' => now(),
        ]);
    }

    /**
     * @param  array<string, array{0: ProductLink, 1: OutboundProduct, 2: string|null, 3: string|null}>  $send
     */
    private function apply(Connection $connection, array $send, PushResult $result): void
    {
        Connection::query()->where('tenant_id', $connection->tenant_id)->whereKey($connection->id)->update(['outbound_failures' => 0, 'last_success_at' => now()]);

        foreach ($send as $key => [$link, $outbound, $priceHash, $stock]) {
            $item = $result->resultFor((string) $key);

            if ($item === null) {
                $this->retry($connection, $link, 'no_result');

                continue;
            }

            match ($item->status) {
                PushStatus::Ok => $this->succeed($connection, $link, $outbound, $item, $priceHash, $stock),
                PushStatus::Retryable => $this->retry($connection, $link, $item->errorCode ?? 'retryable'),
                PushStatus::Rejected => $this->reject($connection, $link, $item->errorCode ?? 'rejected'),
            };
        }
    }

    private function succeed(Connection $connection, ProductLink $link, OutboundProduct $outbound, PushItemResult $item, ?string $priceHash, ?string $stock): void
    {
        $externalId = $item->externalId ?? $link->external_id;

        if ($externalId === null) {
            $this->retry($connection, $link, 'no_external_id');

            return;
        }

        $values = [
            'external_id' => $externalId,
            'external_sku' => $outbound->sku,
            'status' => LinkStatus::Linked->value,
            'publish_attempts' => 0,
            'publish_claimed_until' => null,
            'product_dirty_at' => null,
            'product_synced_hash' => sha1($outbound->sku.'|'.$outbound->name.'|'.$outbound->description),
            'warning' => null,
            'updated_at' => now(),
        ];

        if ($priceHash !== null) {
            $values['price_synced_hash'] = $priceHash;
            $values['price_synced_at'] = now();
        }

        if ($stock !== null) {
            $values['stock_synced_hash'] = sha1($stock);
            $values['stock_synced_at'] = now();
        }

        try {
            $this->row($link)->update($values);
        } catch (UniqueConstraintViolationException) {
            $this->conflict($connection, $link, 'external_linked');
        }
    }

    private function reject(Connection $connection, ProductLink $link, string $code): void
    {
        $creating = $link->status === LinkStatus::Publishing;

        if ($code === 'remote_missing' && ! $creating) {
            $this->row($link)->update(['status' => LinkStatus::Broken->value, 'publish_claimed_until' => null, 'product_dirty_at' => null, 'updated_at' => now()]);
            $this->failed($connection, $link, $code);

            return;
        }

        if ($creating) {
            $this->conflict($connection, $link, in_array($code, self::CONFLICT_CODES, true) ? $code : 'publish_rejected');

            return;
        }

        $this->row($link)->update(['warning' => $code, 'publish_claimed_until' => null, 'product_dirty_at' => null, 'updated_at' => now()]);
        $this->failed($connection, $link, $code);
    }

    private function connection(int $connectionId): Connection
    {
        return Connection::query()->where('tenant_id', (int) $this->tenantContext->currentTenantId())->whereKey($connectionId)->first() ?? throw InvalidChannelOperation::because('connection_not_found');
    }

    private function announce(Connection $connection, int $count): void
    {
        event(new ProductLinksChanged(
            tenantId: (int) $this->tenantContext->currentTenantId(),
            connectionId: $connection->id,
            action: 'publish_requested',
            count: $count,
            productId: null,
            actorId: Auth::id() === null ? null : (int) Auth::id(),
            occurredAt: now()->toImmutable(),
        ));
    }
}
