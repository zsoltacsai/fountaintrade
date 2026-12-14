<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

use FountainTrade\Catalog\Contracts\ProductCatalog;
use FountainTrade\Channels\Contracts\InvalidChannelOperation;
use FountainTrade\Channels\Contracts\LinkStatus;
use FountainTrade\Channels\Events\ProductLinksChanged;
use FountainTrade\Channels\Models\Connection;
use FountainTrade\Channels\Models\ProductLink;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

final readonly class ProductLinks
{
    public const string FLAG = 'channels.connections';

    public const string VIEW = 'channels.connections.view';

    public const string MANAGE = 'channels.links.manage';

    public const int MAX_PER_PAGE = 100;

    public const int MAX_TERM_LENGTH = 100;

    private const int SEARCH_PRODUCTS = 50;

    public function __construct(
        private ChannelsGate $gate,
        private ProductCatalog $catalog,
        private LinkWriter $writer,
        private TenantContext $tenantContext,
    ) {}

    public function list(int $connectionId, ?string $status, string $term, int $page, int $perPage): LinkPage
    {
        $this->gate->authorize(self::FLAG, self::VIEW);
        $this->connection($connectionId);

        $filter = $status === null || $status === '' ? null : (LinkStatus::tryFrom($status) ?? throw InvalidChannelOperation::because('invalid_filter'));
        $term = trim($term);

        if (mb_strlen($term) > self::MAX_TERM_LENGTH) {
            throw InvalidChannelOperation::because('invalid_filter');
        }

        $perPage = max(1, min($perPage, self::MAX_PER_PAGE));
        $page = max(1, $page);
        $query = ProductLink::query()->where('connection_id', $connectionId);

        if ($filter !== null) {
            $query->where('status', $filter->value);
        }

        if ($term !== '') {
            $productIds = array_map(static fn ($product): int => $product->id, $this->catalog->search($term, self::SEARCH_PRODUCTS));
            $like = '%'.addcslashes($term, '\\%_').'%';
            $query->where(static function ($builder) use ($productIds, $like): void {
                $builder->where('external_sku', 'like', $like)->orWhere('external_id', 'like', $like);

                if ($productIds !== []) {
                    $builder->orWhereIn('product_id', $productIds);
                }
            });
        }

        $paginator = $query->orderBy('id')->paginate($perPage, ['*'], 'page', $page);
        $links = $paginator->items();
        $products = $this->catalog->findMany(array_values(array_map(static fn (ProductLink $link): int => $link->product_id, $links)));

        return new LinkPage(
            rows: array_values(array_map(static fn (ProductLink $link): LinkRow => new LinkRow(
                id: $link->id,
                productId: $link->product_id,
                productSku: ($products[$link->product_id] ?? null)?->sku,
                productName: ($products[$link->product_id] ?? null)?->name,
                externalId: $link->external_id,
                externalSku: $link->external_sku,
                status: $link->status,
                matchedBy: $link->matched_by,
            ), $links)),
            total: $paginator->total(),
            page: $page,
            perPage: $perPage,
        );
    }

    /**
     * @return list<array{id: int, sku: string, name: string}>
     */
    public function searchProducts(string $term): array
    {
        $this->gate->authorize(self::FLAG, self::MANAGE);

        $term = trim($term);

        if ($term === '' || mb_strlen($term) > self::MAX_TERM_LENGTH) {
            throw InvalidChannelOperation::because('invalid_filter');
        }

        return array_map(
            static fn ($product): array => ['id' => $product->id, 'sku' => $product->sku, 'name' => $product->name],
            array_values(array_filter($this->catalog->search($term, self::SEARCH_PRODUCTS), static fn ($product): bool => $product->active && ! $product->archived)),
        );
    }

    public function exclude(int $connectionId, int $productId): void
    {
        $this->gate->authorize(self::FLAG, self::MANAGE);
        $this->connection($connectionId);

        if ($this->catalog->find($productId) === null) {
            throw InvalidChannelOperation::because('product_not_found');
        }

        DB::transaction(function () use ($connectionId, $productId): void {
            $existing = ProductLink::query()->lockForUpdate()->where('connection_id', $connectionId)->where('product_id', $productId)->first();

            if ($existing === null) {
                $this->writer->insert($connectionId, $productId, null, null, null, LinkStatus::Excluded, 'manual', $this->actor());
            } else {
                $existing->forceFill(['status' => LinkStatus::Excluded])->save();
            }

            $this->announce($connectionId, 'excluded', 1, $productId);
        });
    }

    public function remove(int $linkId): void
    {
        $this->gate->authorize(self::FLAG, self::MANAGE);

        DB::transaction(function () use ($linkId): void {
            $link = ProductLink::query()->lockForUpdate()->find($linkId) ?? throw InvalidChannelOperation::because('link_not_found');
            $link->delete();
            $this->announce($link->connection_id, 'removed', 1, $link->product_id);
        });
    }

    public function excludeProductEverywhere(int $tenantId, int $productId): int
    {
        return ProductLink::query()->withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('product_id', $productId)
            ->where('status', '!=', LinkStatus::Excluded->value)
            ->update(['status' => LinkStatus::Excluded->value, 'updated_at' => now()]);
    }

    private function connection(int $connectionId): Connection
    {
        return Connection::query()->find($connectionId) ?? throw InvalidChannelOperation::because('connection_not_found');
    }

    private function actor(): ?int
    {
        return Auth::id() === null ? null : (int) Auth::id();
    }

    private function announce(int $connectionId, string $action, int $count, ?int $productId): void
    {
        event(new ProductLinksChanged(
            tenantId: (int) $this->tenantContext->currentTenantId(),
            connectionId: $connectionId,
            action: $action,
            count: $count,
            productId: $productId,
            actorId: $this->actor(),
            occurredAt: now()->toImmutable(),
        ));
    }
}
