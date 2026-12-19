<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

use FountainTrade\Catalog\Contracts\ProductCategoryCatalog;
use FountainTrade\Catalog\Contracts\ProductData;
use FountainTrade\Catalog\Contracts\ProductListFilter;
use FountainTrade\Catalog\Contracts\ProductListing;
use FountainTrade\Channels\Contracts\ProductChannelStatus;
use FountainTrade\Channels\Contracts\ProductChannelStatusSource;
use Illuminate\Support\Facades\Log;
use Throwable;

final readonly class ChannelProducts
{
    public const int PAGE = 50;

    public const int SCAN_BUDGET = 2000;

    public const int SCAN_BATCH = 200;

    /**
     * @param  iterable<ProductChannelStatusSource>  $sources
     */
    public function __construct(
        private ChannelsGate $gate,
        private ProductListing $listing,
        private ProductCategoryCatalog $categories,
        private iterable $sources,
    ) {}

    /**
     * @return list<array{id: int, name: string}>
     */
    public function categories(): array
    {
        $this->gate->authorize(ProductLinks::FLAG, ProductLinks::VIEW);

        return array_map(static fn ($category): array => ['id' => $category->id, 'name' => $category->name], $this->categories->all());
    }

    public function page(?string $term, ?int $categoryId, ?int $afterId, bool $onlyProblems = false): ChannelProductPage
    {
        $this->gate->authorize(ProductLinks::FLAG, ProductLinks::VIEW);

        $names = $this->categoryNames();
        $filter = new ProductListFilter(
            term: $term === null || trim($term) === '' ? null : trim($term),
            categoryIds: $categoryId === null ? [] : [$categoryId],
        );

        if (! $onlyProblems) {
            $products = $this->listing->listing($filter, $afterId, self::PAGE + 1);
            $more = count($products) > self::PAGE;
            $products = array_slice($products, 0, self::PAGE);
            $last = end($products);

            return new ChannelProductPage($this->rows($products, $names), $more && $last !== false ? $last->id : null);
        }

        $rows = [];
        $scanned = 0;

        while ($scanned < self::SCAN_BUDGET) {
            $products = $this->listing->listing($filter, $afterId, self::SCAN_BATCH);

            foreach ($this->rows($products, $names) as $row) {
                $scanned++;
                $afterId = $row->id;

                if ($row->needsAttention) {
                    $rows[] = $row;
                }

                if (count($rows) >= self::PAGE) {
                    return new ChannelProductPage($rows, $row->id);
                }
            }

            if (count($products) < self::SCAN_BATCH) {
                return new ChannelProductPage($rows, null);
            }
        }

        return new ChannelProductPage($rows, $afterId);
    }

    /**
     * @param  list<ProductData>  $products
     * @param  array<int, string>  $names
     * @return list<ChannelProductRow>
     */
    private function rows(array $products, array $names): array
    {
        if ($products === []) {
            return [];
        }

        /** @var array<int, list<ProductChannelStatus>> $byProduct */
        $byProduct = [];

        foreach ($this->sources as $source) {
            try {
                $collected = $source->statusesFor($products);
            } catch (Throwable $exception) {
                Log::warning('channels.product_status_source_failed', ['source' => $source::class, 'exception' => $exception::class]);
                $collected = $this->unavailable($source, $products);
            }

            foreach ($collected as $productId => $statuses) {
                $byProduct[$productId] = [...($byProduct[$productId] ?? []), ...$statuses];
            }
        }

        return array_map(static function (ProductData $product) use ($byProduct, $names): ChannelProductRow {
            $statuses = $byProduct[$product->id] ?? [];

            return new ChannelProductRow(
                $product->id,
                $product->sku,
                $product->name,
                $product->categoryId === null ? null : ($names[$product->categoryId] ?? null),
                $statuses,
                array_any($statuses, static fn (ProductChannelStatus $status): bool => $status->state === ProductChannelStatus::STATE_PROBLEM),
            );
        }, $products);
    }

    /**
     * @param  list<ProductData>  $products
     * @return array<int, list<ProductChannelStatus>>
     */
    private function unavailable(ProductChannelStatusSource $source, array $products): array
    {
        $status = new ProductChannelStatus('source:'.hash('crc32b', $source::class), ProductChannelStatus::KIND_STORE, __('channels::channels.products.unavailable_channel'), ProductChannelStatus::STATE_UNAVAILABLE, ['source_unavailable'], route('channels.index'));
        $statuses = [];

        foreach ($products as $product) {
            $statuses[$product->id] = [$status];
        }

        return $statuses;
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
}
