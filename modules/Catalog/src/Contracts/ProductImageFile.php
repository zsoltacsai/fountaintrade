<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Contracts;

final readonly class ProductImageFile
{
    /**
     * @param  resource  $stream
     */
    public function __construct(
        public mixed $stream,
        public ProductImageSize $size,
        public string $version,
        public string $mimeType = 'image/webp',
    ) {}
}
