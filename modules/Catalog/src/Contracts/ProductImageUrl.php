<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Contracts;

use Carbon\CarbonImmutable;
use SensitiveParameter;

final readonly class ProductImageUrl
{
    public function __construct(
        #[SensitiveParameter] public string $url,
        public CarbonImmutable $expiresAt,
        public ProductImageSize $size,
        public string $version,
        public string $mimeType = 'image/webp',
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'url' => '[redacted]',
            'expiresAt' => $this->expiresAt,
            'size' => $this->size,
            'version' => $this->version,
            'mimeType' => $this->mimeType,
        ];
    }
}
