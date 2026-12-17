<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Http\Controllers;

use FountainTrade\Catalog\Models\Product;
use FountainTrade\Catalog\Services\ProductImages;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final readonly class ChannelProductImageController
{
    public function __construct(private ProductImages $images, private Entitlements $entitlements) {}

    public function __invoke(string $tenant, string $product, string $version, string $size): StreamedResponse|Response
    {
        if (strlen($tenant) > 18 || strlen($product) > 18) {
            abort(404);
        }

        $productId = (int) $product;

        try {
            $stream = Product::forTenant((int) $tenant, function () use ($productId, $version, $size) {
                if (! $this->entitlements->hasModule('catalog')) {
                    return null;
                }

                $model = Product::query()->whereKey($productId)->first();

                if ($model === null || $model->image_version !== $version) {
                    return null;
                }

                return $this->images->stream($model, $size);
            });
        } catch (MissingTenantContext) {
            $stream = null;
        }

        if ($stream === null) {
            abort(404);
        }

        return response()->stream(static function () use ($stream): void {
            fpassthru($stream);
            fclose($stream);
        }, 200, [
            'Content-Type' => 'image/webp',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }
}
