<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

use FountainTrade\Catalog\Contracts\ProductData;
use FountainTrade\Channels\Models\Connection;
use FountainTrade\Channels\Models\PublishSelection;

final class PublishSelectionRule
{
    public const string SCOPE_ALL = 'all';

    public const string SCOPE_SELECTED = 'selected';

    /**
     * @param  array<int, true>  $included
     * @param  array<int, true>  $excluded
     * @param  list<int>  $categoryIds
     */
    private function __construct(
        private readonly string $scope,
        private readonly array $included,
        private readonly array $excluded,
        private readonly array $categoryIds,
    ) {}

    public static function for(Connection $connection): self
    {
        $included = [];
        $excluded = [];

        $rows = PublishSelection::query()
            ->where('tenant_id', $connection->tenant_id)
            ->where('connection_id', $connection->id)
            ->toBase()
            ->select(['product_id', 'mode'])
            ->cursor();

        foreach ($rows as $row) {
            if ($row->mode === PublishSelection::INCLUDE) {
                $included[(int) $row->product_id] = true;
            } else {
                $excluded[(int) $row->product_id] = true;
            }
        }

        return new self((string) ($connection->publish_scope ?? self::SCOPE_SELECTED), $included, $excluded, $connection->publish_category_ids ?? []);
    }

    public function allows(ProductData $product): bool
    {
        if ($this->scope === self::SCOPE_SELECTED) {
            return isset($this->included[$product->id]);
        }

        if (isset($this->excluded[$product->id])) {
            return false;
        }

        return $this->categoryIds === [] || ($product->categoryId !== null && in_array($product->categoryId, $this->categoryIds, true));
    }
}
