<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsFeeds\Services;

use FountainTrade\Catalog\Contracts\ProductCatalog;
use FountainTrade\Catalog\Contracts\ProductCategoryCatalog;
use FountainTrade\Catalog\Contracts\ProductData;
use FountainTrade\Catalog\Contracts\ProductListFilter;
use FountainTrade\Catalog\Contracts\ProductListing;
use FountainTrade\ChannelsFeeds\InvalidFeedOperation;
use FountainTrade\ChannelsFeeds\Models\FeedProfile;
use FountainTrade\ChannelsFeeds\Models\FeedSelection;
use Illuminate\Support\Facades\DB;

final readonly class FeedSelections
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
        private FeedGate $gate,
        private ProductListing $listing,
        private ProductCatalog $catalog,
        private ProductCategoryCatalog $categories,
        private FeedItemFactory $items,
        private FeedStockLookup $stock,
        private FeedBrandNames $brands,
    ) {}

    /**
     * @return list<array{id: int, name: string}>
     */
    public function categories(): array
    {
        $this->gate->authorize(FeedGate::VIEW);

        return array_map(static fn ($category): array => ['id' => $category->id, 'name' => $category->name], $this->categories->all());
    }

    /**
     * @return array{id: int, name: string, scope: string, category_ids: list<int>}
     */
    public function describe(int $profileId): array
    {
        $profile = $this->load($this->gate->authorize(FeedGate::VIEW), $profileId);

        return [
            'id' => $profile->id,
            'name' => $profile->name,
            'scope' => $profile->scope,
            'category_ids' => ($profile->category_ids ?? []),
        ];
    }

    public function page(int $profileId, ?string $term, ?int $categoryId, ?int $afterId, bool $onlyProblems = false): FeedProductPage
    {
        $profile = $this->load($this->gate->authorize(FeedGate::VIEW), $profileId);
        $rule = FeedSelectionRule::for($profile);
        $names = $this->categoryNames();
        $filter = $this->filter($term, $categoryId);

        if (! $onlyProblems) {
            $products = $this->listing->listing($filter, $afterId, self::PAGE + 1);
            $more = count($products) > self::PAGE;
            $products = array_slice($products, 0, self::PAGE);
            $levels = $this->levels($profile, $products);
            $rows = array_map(fn (ProductData $product): FeedProductRow => $this->row($profile, $rule, $names, $product, $levels), $products);
            $last = end($products);

            return new FeedProductPage($rows, $more && $last !== false ? $last->id : null);
        }

        $rows = [];
        $scanned = 0;

        while ($scanned < self::SCAN_BUDGET) {
            $products = $this->listing->listing($filter, $afterId, self::SCAN_BATCH);
            $levels = $this->levels($profile, $products);

            foreach ($products as $product) {
                $scanned++;
                $afterId = $product->id;
                $row = $this->row($profile, $rule, $names, $product, $levels);

                if ($row->needsAttention) {
                    $rows[] = $row;
                }

                if (count($rows) >= self::PAGE) {
                    return new FeedProductPage($rows, $product->id);
                }
            }

            if (count($products) < self::SCAN_BATCH) {
                return new FeedProductPage($rows, null);
            }
        }

        return new FeedProductPage($rows, $afterId);
    }

    /**
     * @param  list<ProductData>  $products
     * @return array<int, FeedProductRow>
     */
    public function rowsFor(FeedProfile $profile, array $products): array
    {
        $rule = FeedSelectionRule::for($profile);
        $names = $this->categoryNames();
        $levels = $this->levels($profile, $products);
        $rows = [];

        foreach ($products as $product) {
            $rows[$product->id] = $this->row($profile, $rule, $names, $product, $levels);
        }

        return $rows;
    }

    public function summary(int $profileId): FeedSelectionSummary
    {
        $profile = $this->load($this->gate->authorize(FeedGate::VIEW), $profileId);
        $total = $this->listing->countMatching(new ProductListFilter);

        if ($total > self::SCAN_CAP) {
            return $this->estimate($profile, $total);
        }

        $rule = FeedSelectionRule::for($profile);
        $inFeed = 0;
        $problems = 0;
        $warnings = 0;
        $afterId = null;

        $names = $this->categoryNames();

        do {
            $products = $this->listing->listing(new ProductListFilter, $afterId, self::SCAN_BATCH);
            $levels = $this->levels($profile, $products);

            foreach ($products as $product) {
                $afterId = $product->id;

                if (! $rule->allows($product)) {
                    continue;
                }

                $diagnosis = $this->items->diagnose($profile, $product, $this->available($profile, $levels, $product), $this->hasCategoryPath($product, $names), $this->brands->effective($profile, $product));

                if ($diagnosis->blockers !== []) {
                    $problems++;
                } else {
                    $inFeed++;
                    $warnings += $diagnosis->warnings === [] ? 0 : 1;
                }
            }
        } while (count($products) === self::SCAN_BATCH);

        return new FeedSelectionSummary($inFeed, $total - $inFeed, $total, $problems, $warnings);
    }

    private function estimate(FeedProfile $profile, int $total): FeedSelectionSummary
    {
        $categoryIds = ($profile->category_ids ?? []);

        if ($profile->scope === FeedProfile::SCOPE_SELECTED) {
            $inFeed = $this->countActive($this->productIdsWithMode($profile, FeedSelection::INCLUDE), []);
        } else {
            $base = $this->listing->countMatching(new ProductListFilter(categoryIds: $categoryIds));
            $inFeed = $base - $this->countActive($this->productIdsWithMode($profile, FeedSelection::EXCLUDE), $categoryIds);
        }

        $inFeed = max(0, min($inFeed, $total));

        return new FeedSelectionSummary($inFeed, $total - $inFeed, $total, null, null);
    }

    /**
     * @param  array<int, string>  $names
     * @param  array<int, bool>  $levels
     */
    private function row(FeedProfile $profile, FeedSelectionRule $rule, array $names, ProductData $product, array $levels): FeedProductRow
    {
        $selected = $rule->allows($product);
        $diagnosis = $this->items->diagnose($profile, $product, $this->available($profile, $levels, $product), $this->hasCategoryPath($product, $names), $this->brands->effective($profile, $product));
        $reasons = $selected ? $diagnosis->blockers : ['not_selected', ...$diagnosis->blockers];
        $warnings = $selected && $diagnosis->blockers === [] ? $diagnosis->warnings : [];

        return new FeedProductRow(
            $product->id,
            $product->sku,
            $product->name,
            $product->categoryId === null ? null : ($names[$product->categoryId] ?? null),
            $product->salePriceGross === null ? null : $product->salePriceGross->majorAmount().' '.$product->salePriceGross->currencyCode(),
            $selected && $diagnosis->blockers === [],
            $reasons,
            $warnings,
            $selected && ($diagnosis->blockers !== [] || $warnings !== []),
        );
    }

    /**
     * @param  list<ProductData>  $products
     * @return array<int, bool>
     */
    private function levels(FeedProfile $profile, array $products): array
    {
        return $profile->only_in_stock ? $this->stock->inStock($products) : [];
    }

    /**
     * @param  array<int, bool>  $levels
     */
    private function available(FeedProfile $profile, array $levels, ProductData $product): bool
    {
        return ! $profile->only_in_stock || ($levels[$product->id] ?? false);
    }

    /**
     * @param  list<int>  $productIds
     *
     * @throws InvalidFeedOperation
     */
    public function apply(int $profileId, array $productIds, string $action): int
    {
        $profile = $this->load($this->gate->authorize(FeedGate::MANAGE), $profileId);
        $this->assertAction($action);

        $unique = array_values(array_unique(array_map(intval(...), $productIds)));

        if ($unique === [] || count($unique) > self::BATCH) {
            throw InvalidFeedOperation::because('invalid_selection');
        }

        return $this->write($profile, array_keys($this->catalog->findMany($unique)), $action);
    }

    /**
     * @throws InvalidFeedOperation
     */
    public function applyToFilter(int $profileId, ?string $term, ?int $categoryId, string $action): int
    {
        $profile = $this->load($this->gate->authorize(FeedGate::MANAGE), $profileId);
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
            $changed += $this->write($profile, $chunk, $action);
        }

        return $changed;
    }

    /**
     * @param  list<int>  $categoryIds
     *
     * @throws InvalidFeedOperation
     */
    public function setScope(int $profileId, string $scope, array $categoryIds): void
    {
        $profile = $this->load($this->gate->authorize(FeedGate::MANAGE), $profileId);

        if (! in_array($scope, [FeedProfile::SCOPE_ALL, FeedProfile::SCOPE_SELECTED], true)) {
            throw InvalidFeedOperation::because('invalid_scope');
        }

        $unique = array_values(array_unique(array_map(intval(...), $categoryIds)));
        $known = array_map(static fn ($category): int => $category->id, $this->categories->all());

        if (count($unique) > 100 || array_diff($unique, $known) !== []) {
            throw InvalidFeedOperation::because('invalid_category');
        }

        $profile->forceFill(['scope' => $scope, 'category_ids' => $unique === [] ? null : $unique])->save();
    }

    /**
     * @param  list<int>  $productIds
     */
    private function write(FeedProfile $profile, array $productIds, string $action): int
    {
        if ($productIds === []) {
            return 0;
        }

        return DB::transaction(function () use ($profile, $productIds, $action): int {
            $query = FeedSelection::query()
                ->where('tenant_id', $profile->tenant_id)
                ->where('profile_id', $profile->id);

            if ($action === self::ACTION_RESET) {
                return (clone $query)->whereIn('product_id', $productIds)->delete();
            }

            $existing = (clone $query)->whereIn('product_id', $productIds)->count();

            if ((clone $query)->count() - $existing + count($productIds) > self::SELECTION_LIMIT) {
                throw InvalidFeedOperation::because('selection_limit_reached');
            }

            $mode = $action === self::ACTION_ADD ? FeedSelection::INCLUDE : FeedSelection::EXCLUDE;
            $now = now();

            FeedSelection::query()->upsert(
                array_map(static fn (int $productId): array => [
                    'tenant_id' => $profile->tenant_id,
                    'profile_id' => $profile->id,
                    'product_id' => $productId,
                    'mode' => $mode,
                    'created_at' => $now,
                    'updated_at' => $now,
                ], $productIds),
                ['tenant_id', 'profile_id', 'product_id'],
                ['mode', 'updated_at'],
            );

            return count($productIds);
        });
    }

    /**
     * @return list<int>
     */
    private function productIdsWithMode(FeedProfile $profile, string $mode): array
    {
        return array_values(array_map(intval(...), FeedSelection::query()
            ->where('tenant_id', $profile->tenant_id)
            ->where('profile_id', $profile->id)
            ->where('mode', $mode)
            ->pluck('product_id')
            ->all()));
    }

    /**
     * @param  list<int>  $productIds
     * @param  list<int>  $categoryIds
     */
    private function countActive(array $productIds, array $categoryIds): int
    {
        $count = 0;

        foreach (array_chunk($productIds, self::BATCH) as $chunk) {
            foreach ($this->catalog->findMany($chunk) as $product) {
                if ($product->active && ! $product->archived && ($categoryIds === [] || ($product->categoryId !== null && in_array($product->categoryId, $categoryIds, true)))) {
                    $count++;
                }
            }
        }

        return $count;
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

    /**
     * @param  array<int, string>  $names
     */
    private function hasCategoryPath(ProductData $product, array $names): bool
    {
        return $product->categoryId !== null && isset($names[$product->categoryId]);
    }

    private function assertAction(string $action): void
    {
        if (! in_array($action, [self::ACTION_ADD, self::ACTION_REMOVE, self::ACTION_RESET], true)) {
            throw InvalidFeedOperation::because('invalid_action');
        }
    }

    private function load(int $tenantId, int $profileId): FeedProfile
    {
        return FeedProfile::query()
            ->where('tenant_id', $tenantId)
            ->where('id', $profileId)
            ->first() ?? throw InvalidFeedOperation::because('feed_not_found');
    }
}
