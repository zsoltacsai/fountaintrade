<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Contracts;

interface ProductImageSource
{
    /**
     * @throws CatalogUnavailable
     */
    public function temporaryUrl(int|string $productId, ProductImageSize $size): ?ProductImageUrl;

    /**
     * @throws CatalogUnavailable
     */
    public function open(int|string $productId, ProductImageSize $size): ?ProductImageFile;
}
