<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

use FountainTrade\Catalog\Contracts\ProductCatalog;
use FountainTrade\Catalog\Contracts\ProductCategoryCatalog;
use FountainTrade\Catalog\Contracts\ProductData;
use FountainTrade\Catalog\Contracts\ProductListFilter;
use FountainTrade\Catalog\Contracts\ProductListing;
use FountainTrade\Channels\Contracts\InvalidChannelOperation;
use FountainTrade\Channels\Contracts\LinkStatus;
use FountainTrade\Channels\Models\Connection;
use FountainTrade\Channels\Models\ProductLink;
use FountainTrade\Channels\Models\PublishSelection;
use Illuminate\Support\Facades\DB;

final readonly class PublishSelections
{
    public const string ACTION_ADD = 'add';

    public const string ACTION_REMOVE = 'remove';

    public const string ACTION_RESET = 'reset';

    public const int PAGE = 50;

    public const int BATCH = 500;

    public const int FILTER_CAP = 5000;

    public const int SELECTION_LIMIT = 20000;

    public const int SCAN_CAP = 20000;

    public const int SCAN_BUDGET = 2000;

    public const int SCAN_BATCH = 200;

    public function __construct(
        private ChannelsGate $gate,
        private ProductListing $listing,
        private ProductCatalog $catalog,
        private ProductCategoryCatalog $categories,
        private ProductPublisher $publisher,
    ) {}

    /**
     * @return list<array{id: int, name: string}>
     */
    public function categories(int $connectionId): array
    {
        $this->authorizeView();
        $this->connection($connectionId);

        return array_map(static fn ($category): array => ['id' => $category->id, 'name' => $category->name], $this->categories->all());
    }

    /**
     * @return array{id: int, name: string, scope: string, category_ids: list<int>, auto: bool}
     */
    public function describe(int $connectionId): array
    {
        $this->authorizeView();
        $connection = $this->connection($connectionId);

        return [
            'id' => $connection->id,
            'name' => $connection->name,
            'scope' => (string) ($connection->publish_scope ?? PublishSelectionRule::SCOPE_SELECTED),
            'category_ids' => $connection->publish_category_ids ?? [],
            'auto' => (bool) $connection->publish_auto,
        ];
    }

    public function page(int $connectionId, ?string $term, ?int $categoryId, ?int $afterId, bool $onlyProblems = false): PublishPage
    {
        $this->authorizeView();
        $connection = $this->connection($connectionId);
        $rule = PublishSelectionRule::for($connection);
        $names = $this->categoryNames();
        $filter = $this->filter($term, $categoryId);

        if (! $onlyProblems) {
            $products = $this->listing->listing($filter, $afterId, self::PAGE + 1);
            $more = count($products) > self::PAGE;
            $products = array_slice($products, 0, self::PAGE);
            $links = $this->links($connection, $products);
            $rows = array_map(fn (ProductData $product): PublishRow => $this->row($rule, $names, $product, $links[$product->id] ?? null), $products);
            $last = end($products);

            return new PublishPage($rows, $more && $last !== false ? $last->id : null);
        }

        $rows = [];
        $scanned = 0;

        while ($scanned < self::SCAN_BUDGET) {
            $products = $this->listing->listing($filter, $afterId, self::SCAN_BATCH);
            $links = $this->links($connection, $products);

            foreach ($products as $product) {
                $scanned++;
                $afterId = $product->id;
                $row = $this->row($rule, $names, $product, $links[$product->id] ?? null);

                if ($row->needsAttention) {
                    $rows[] = $row;
                }

                if (count($rows) >= self::PAGE) {
                    return new PublishPage($rows, $product->id);
                }
            }

            if (count($products) < self::SCAN_BATCH) {
                return new PublishPage($rows, null);
            }
        }

        return new PublishPage($rows, $afterId);
    }

    public function summary(int $connectionId): PublishSummary
    {
        $this->authorizeView();
        $connection = $this->connection($connectionId);
        $rule = PublishSelectionRule::for($connection);
        $total = $this->listing->countMatching(new ProductListFilter);
        $counts = ['selected' => 0, 'to_create' => 0, 'to_update' => 0, 'pending' => 0, 'problems' => 0, 'matched' => 0];
        $scanned = 0;
        $afterId = null;

        do {
            $products = $this->listing->listing(new ProductListFilter, $afterId, self::SCAN_BATCH);
            $links = $this->links($connection, $products);

            foreach ($products as $product) {
                $scanned++;
                $afterId = $product->id;

                if (! $rule->allows($product)) {
                    continue;
                }

                $counts['selected']++;
                $state = $this->state($links[$product->id] ?? null, $product);

                match ($state) {
                    'none' => $counts['to_create']++,
                    'on_shop' => $counts['to_update']++,
                    'publishing' => $counts['pending']++,
                    'matched' => $counts['matched']++,
                    'conflict', 'broken', 'sku_missing' => $counts['problems']++,
                    default => null,
                };
            }
        } while (count($products) === self::SCAN_BATCH && $scanned < self::SCAN_CAP);

        $exact = $total <= self::SCAN_CAP;

        return new PublishSummary(
            $total,
            $counts['selected'],
            $counts['to_create'],
            $counts['to_update'],
            $counts['pending'],
            $counts['problems'],
            $counts['matched'],
            max(0, $total - $counts['selected']),
            $exact,
        );
    }

    /**
     * @param  list<int>  $productIds
     *
     * @throws InvalidChannelOperation
     */
    public function apply(int $connectionId, array $productIds, string $action): int
    {
        $connection = $this->authorizeManage($connectionId);
        $this->assertAction($action);

        $unique = array_values(array_unique(array_map(intval(...), $productIds)));

        if ($unique === [] || count($unique) > self::BATCH) {
            throw InvalidChannelOperation::because('invalid_product_selection');
        }

        $known = array_keys($this->catalog->findMany($unique));
        $changed = $this->write($connection, $known, $action);
        $this->alignLinks($connection, $known);

        return $changed;
    }

    /**
     * @throws InvalidChannelOperation
     */
    public function applyToFilter(int $connectionId, ?string $term, ?int $categoryId, string $action): int
    {
        $connection = $this->authorizeManage($connectionId);
        $this->assertAction($action);

        $filter = $this->filter($term, $categoryId);
        $ids = [];
        $afterId = null;

        while (count($ids) < self::FILTER_CAP) {
            $page = $this->listing->listing($filter, $afterId, 200);

            foreach ($page as $product) {
                $ids[] = $product->id;
            }

            $last = end($page);

            if (count($page) < 200 || $last === false) {
                break;
            }

            $afterId = $last->id;
        }

        $changed = 0;

        foreach (array_chunk(array_slice($ids, 0, self::FILTER_CAP), self::BATCH) as $chunk) {
            $changed += $this->write($connection, $chunk, $action);
            $this->alignLinks($connection, $chunk);
        }

        return $changed;
    }

    /**
     * @param  list<int>  $categoryIds
     *
     * @throws InvalidChannelOperation
     */
    public function setScope(int $connectionId, string $scope, array $categoryIds): void
    {
        $connection = $this->authorizeManage($connectionId);

        if (! in_array($scope, [PublishSelectionRule::SCOPE_ALL, PublishSelectionRule::SCOPE_SELECTED], true)) {
            throw InvalidChannelOperation::because('invalid_scope');
        }

        $unique = array_values(array_unique(array_map(intval(...), $categoryIds)));
        $known = array_map(static fn ($category): int => $category->id, $this->categories->all());

        if (count($unique) > 100 || array_diff($unique, $known) !== []) {
            throw InvalidChannelOperation::because('invalid_category');
        }

        $connection->forceFill(['publish_scope' => $scope, 'publish_category_ids' => $unique === [] ? null : $unique])->save();
        $this->alignLinks($connection, null);
    }

    /**
     * @throws InvalidChannelOperation
     */
    public function setAuto(int $connectionId, bool $auto): void
    {
        $connection = $this->authorizeManage($connectionId);

        $connection->forceFill(['publish_auto' => $auto])->save();
    }

    /**
     * @throws InvalidChannelOperation
     */
    public function start(int $connectionId, ?int $afterId): PublishProgress
    {
        $connection = $this->authorizeManage($connectionId);
        $rule = PublishSelectionRule::for($connection);
        $candidates = [];
        $scanned = 0;
        $filter = new ProductListFilter;

        while ($scanned < self::SCAN_BUDGET && count($candidates) < ProductPublisher::MAX_PER_REQUEST) {
            $products = $this->listing->listing($filter, $afterId, self::SCAN_BATCH);
            $links = $this->links($connection, $products);

            foreach ($products as $product) {
                $scanned++;
                $afterId = $product->id;

                if ($rule->allows($product) && in_array($this->state($links[$product->id] ?? null, $product), ['none', 'publishing', 'on_shop', 'sku_missing'], true)) {
                    $candidates[] = $product->id;
                }

                if (count($candidates) >= ProductPublisher::MAX_PER_REQUEST) {
                    break 2;
                }
            }

            if (count($products) < self::SCAN_BATCH) {
                $afterId = null;

                break;
            }
        }

        $result = $candidates === [] ? new PublishRequestResult : $this->publisher->request($connectionId, $candidates);

        return new PublishProgress($result, count($candidates), $afterId);
    }

    /**
     * @param  list<int>  $productIds
     */
    public function alignLinks(Connection $connection, ?array $productIds): void
    {
        $rule = PublishSelectionRule::for($connection);
        $query = ProductLink::query()
            ->where('tenant_id', $connection->tenant_id)
            ->where('connection_id', $connection->id)
            ->whereNotNull('publish_key');

        if ($productIds !== null) {
            $query->whereIn('product_id', $productIds);
        }

        $query->orderBy('id')->chunkById(self::BATCH, function ($links) use ($rule): void {
            $products = $this->catalog->findMany(array_values($links->pluck('product_id')->map(static fn (mixed $id): int => (int) $id)->all()));

            foreach ($links as $link) {
                $product = $products[$link->product_id] ?? null;

                if ($product === null) {
                    continue;
                }

                $allowed = $rule->allows($product);

                if (! $allowed && in_array($link->status, [LinkStatus::Linked, LinkStatus::Publishing, LinkStatus::Conflict], true)) {
                    $link->forceFill(['status' => LinkStatus::Excluded])->save();
                } elseif ($allowed && $link->status === LinkStatus::Excluded) {
                    $link->forceFill([
                        'status' => $link->external_id === null ? LinkStatus::Publishing : LinkStatus::Linked,
                        'publish_attempts' => 0,
                        'publish_claimed_until' => null,
                        'warning' => null,
                    ])->save();
                }
            }
        });
    }

    /**
     * @param  list<int>  $productIds
     */
    private function write(Connection $connection, array $productIds, string $action): int
    {
        if ($productIds === []) {
            return 0;
        }

        return DB::transaction(function () use ($connection, $productIds, $action): int {
            $query = PublishSelection::query()
                ->where('tenant_id', $connection->tenant_id)
                ->where('connection_id', $connection->id);

            if ($action === self::ACTION_RESET) {
                return (clone $query)->whereIn('product_id', $productIds)->delete();
            }

            $existing = (clone $query)->whereIn('product_id', $productIds)->count();

            if ((clone $query)->count() - $existing + count($productIds) > self::SELECTION_LIMIT) {
                throw InvalidChannelOperation::because('selection_limit_reached');
            }

            $mode = $action === self::ACTION_ADD ? PublishSelection::INCLUDE : PublishSelection::EXCLUDE;
            $now = now();

            PublishSelection::query()->upsert(
                array_map(static fn (int $productId): array => [
                    'tenant_id' => $connection->tenant_id,
                    'connection_id' => $connection->id,
                    'product_id' => $productId,
                    'mode' => $mode,
                    'created_at' => $now,
                    'updated_at' => $now,
                ], $productIds),
                ['connection_id', 'product_id'],
                ['mode', 'updated_at'],
            );

            return count($productIds);
        });
    }

    /**
     * @param  list<ProductData>  $products
     * @return array<int, ProductLink>
     */
    private function links(Connection $connection, array $products): array
    {
        if ($products === []) {
            return [];
        }

        $links = [];

        foreach (ProductLink::query()
            ->where('tenant_id', $connection->tenant_id)
            ->where('connection_id', $connection->id)
            ->whereIn('product_id', array_map(static fn (ProductData $product): int => $product->id, $products))
            ->get() as $link) {
            $links[$link->product_id] = $link;
        }

        return $links;
    }

    private function state(?ProductLink $link, ProductData $product): string
    {
        if ($link === null) {
            return trim($product->sku) === '' ? 'sku_missing' : 'none';
        }

        return match ($link->status) {
            LinkStatus::Publishing => $link->warning !== null ? 'conflict' : 'publishing',
            LinkStatus::Conflict => 'conflict',
            LinkStatus::Broken => 'broken',
            LinkStatus::Excluded => 'excluded',
            LinkStatus::Linked => $link->publish_key !== null && $link->external_id !== null ? 'on_shop' : 'matched',
        };
    }

    /**
     * @param  array<int, string>  $names
     */
    private function row(PublishSelectionRule $rule, array $names, ProductData $product, ?ProductLink $link): PublishRow
    {
        $selected = $rule->allows($product);
        $state = $this->state($link, $product);
        $reasons = [];

        if (! $selected) {
            $reasons[] = 'not_selected';
        }

        if ($selected && in_array($state, ['conflict', 'broken', 'sku_missing'], true)) {
            $reasons[] = $state === 'conflict' ? ($link->warning ?? 'conflict') : $state;
        }

        return new PublishRow(
            $product->id,
            $product->sku,
            $product->name,
            $product->categoryId === null ? null : ($names[$product->categoryId] ?? null),
            $selected,
            $state,
            $reasons,
            $selected && in_array($state, ['conflict', 'broken', 'sku_missing'], true),
        );
    }

    private function filter(?string $term, ?int $categoryId): ProductListFilter
    {
        return new ProductListFilter(
            term: $term === null || trim($term) === '' ? null : trim($term),
            categoryIds: $categoryId === null ? [] : [$categoryId],
        );
    }

    /**
     * @return array<int, string>
     */
    private function categoryNames(): array
    {
        $names = [];

        foreach ($this->categories->all() as $category) {
            $names[$category->id] = $category->name;
        }

        return $names;
    }

    private function assertAction(string $action): void
    {
        if (! in_array($action, [self::ACTION_ADD, self::ACTION_REMOVE, self::ACTION_RESET], true)) {
            throw InvalidChannelOperation::because('invalid_action');
        }
    }

    private function authorizeView(): void
    {
        $this->gate->authorize(ProductPublisher::FLAG, ProductLinks::VIEW);
    }

    private function authorizeManage(int $connectionId): Connection
    {
        $this->gate->authorize(ProductPublisher::FLAG, ProductLinks::MANAGE);

        return $this->connection($connectionId);
    }

    private function connection(int $connectionId): Connection
    {
        return Connection::query()->find($connectionId) ?? throw InvalidChannelOperation::because('connection_not_found');
    }
}
