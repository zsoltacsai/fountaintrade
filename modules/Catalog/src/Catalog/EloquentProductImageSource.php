<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Catalog;

use FountainTrade\Catalog\Contracts\CatalogUnavailable;
use FountainTrade\Catalog\Contracts\ProductImageFile;
use FountainTrade\Catalog\Contracts\ProductImageSize;
use FountainTrade\Catalog\Contracts\ProductImageSource;
use FountainTrade\Catalog\Contracts\ProductImageUrl;
use FountainTrade\Catalog\Models\Product;
use FountainTrade\Catalog\Services\ProductImages;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use Illuminate\Support\Facades\URL;

final readonly class EloquentProductImageSource implements ProductImageSource
{
    public const string ROUTE = 'catalog.channel-images.show';

    public function __construct(
        private ProductImages $images,
        private Entitlements $entitlements,
        private TenantContext $tenantContext,
    ) {}

    public function temporaryUrl(int|string $productId, ProductImageSize $size): ?ProductImageUrl
    {
        $product = $this->imaged($productId);
        $version = $product?->image_version;

        if ($product === null || $version === null || ! $this->images->exists($product, $size->value)) {
            return null;
        }

        $expiresAt = now()->addSeconds(self::lifetimeSeconds())->toImmutable();

        return new ProductImageUrl(
            url: URL::temporarySignedRoute(self::ROUTE, $expiresAt, [
                'tenant' => $product->tenant_id,
                'product' => $product->id,
                'version' => $version,
                'size' => $size->value,
            ]),
            expiresAt: $expiresAt,
            size: $size,
            version: $version,
        );
    }

    public function open(int|string $productId, ProductImageSize $size): ?ProductImageFile
    {
        $product = $this->imaged($productId);
        $version = $product?->image_version;

        if ($product === null || $version === null) {
            return null;
        }

        $stream = $this->images->stream($product, $size->value);

        return $stream === null ? null : new ProductImageFile($stream, $size, $version);
    }

    public static function lifetimeSeconds(): int
    {
        return max(30, min(3600, (int) config('catalog.images.channel_url_seconds')));
    }

    private function imaged(int|string $productId): ?Product
    {
        if (! $this->entitlements->hasModule('catalog')) {
            throw CatalogUnavailable::notEntitled();
        }

        if (is_string($productId) && ! ctype_digit($productId)) {
            return null;
        }

        $tenantId = $this->tenantContext->currentTenantId();

        if ($tenantId === null || $tenantId === '') {
            throw MissingTenantContext::forModel(Product::class);
        }

        $product = Product::query()
            ->where('tenant_id', (int) $tenantId)
            ->withoutTrashed()
            ->whereKey((int) $productId)
            ->first();

        return $product === null || $product->image_version === null ? null : $product;
    }
}
