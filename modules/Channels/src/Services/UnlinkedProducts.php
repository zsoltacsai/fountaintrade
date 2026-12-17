<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

use Carbon\CarbonImmutable;
use FountainTrade\Catalog\Contracts\CatalogUnavailable;
use FountainTrade\Catalog\Contracts\ProductCatalog;
use FountainTrade\Channels\Models\ProductLink;

final readonly class UnlinkedProducts
{
    public const int PAGE = 500;

    public const int MAX_PAGES = 20;

    public function __construct(private ProductCatalog $catalog) {}

    /**
     * @return array{count: int, capped: bool}
     */
    public function count(int $connectionId): array
    {
        $linked = array_flip(ProductLink::query()->where('connection_id', $connectionId)->pluck('product_id')->map(static fn (mixed $id): int => (int) $id)->all());
        $count = 0;
        $since = CarbonImmutable::createFromTimestamp(0);
        $afterId = null;

        try {
            for ($page = 0; $page < self::MAX_PAGES; $page++) {
                $products = $this->catalog->changedSince($since, $afterId, self::PAGE);

                foreach ($products as $product) {
                    if (! $product->archived && ! isset($linked[$product->id])) {
                        $count++;
                    }
                }

                $last = end($products);

                if (count($products) < self::PAGE || $last === false || $last->updatedAt === null) {
                    return ['count' => $count, 'capped' => false];
                }

                $since = $last->updatedAt;
                $afterId = $last->id;
            }
        } catch (CatalogUnavailable) {
            return ['count' => 0, 'capped' => false];
        }

        return ['count' => $count, 'capped' => true];
    }
}
