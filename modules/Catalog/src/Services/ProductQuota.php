<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Services;

use Closure;
use FountainTrade\Catalog\Models\Product;
use FountainTrade\Core\Contracts\Entitlements\LimitExceeded;
use FountainTrade\Core\Contracts\Entitlements\QuotaGate;
use Illuminate\Validation\ValidationException;

final readonly class ProductQuota
{
    public function __construct(private QuotaGate $gate) {}

    /**
     * @template TResult
     *
     * @param  Closure(): TResult  $write
     * @return TResult
     */
    public function guard(Closure $write, string $field = 'sku'): mixed
    {
        try {
            return $this->gate->within('products', static fn (): int => Product::query()->count(), $write);
        } catch (LimitExceeded) {
            throw ValidationException::withMessages([$field => __('catalog::products.limit_exceeded')]);
        }
    }
}
