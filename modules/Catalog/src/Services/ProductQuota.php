<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Services;

use FountainTrade\Catalog\Models\Product;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use Illuminate\Validation\ValidationException;

final readonly class ProductQuota
{
    public function __construct(private Entitlements $entitlements) {}

    public function assertRoomForOne(string $field = 'sku'): void
    {
        $limit = $this->entitlements->limit('products');

        if ($limit !== null && Product::query()->count() + 1 > $limit) {
            throw ValidationException::withMessages([$field => __('catalog::products.limit_exceeded')]);
        }
    }
}
