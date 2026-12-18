<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Tests\Support;

use Carbon\CarbonImmutable;
use FountainTrade\Catalog\Contracts\CatalogUnavailable;
use FountainTrade\Catalog\Contracts\ProductImageFile;
use FountainTrade\Catalog\Contracts\ProductImageSize;
use FountainTrade\Catalog\Contracts\ProductImageSource;
use FountainTrade\Catalog\Contracts\ProductImageUrl;
use Throwable;

final class StubImageSource implements ProductImageSource
{
    public const string URL = 'https://app.example.com/catalog/channel-images/1/2/v1/original?signature=canary-signature-9876';

    /**
     * @var list<array{0: int|string, 1: ProductImageSize}>
     */
    public array $calls = [];

    public function __construct(private readonly bool $unavailable = false, private readonly bool $missing = false, private readonly ?Throwable $throws = null) {}

    public function temporaryUrl(int|string $productId, ProductImageSize $size): ?ProductImageUrl
    {
        $this->calls[] = [$productId, $size];

        if ($this->throws !== null) {
            throw $this->throws;
        }

        if ($this->unavailable) {
            throw CatalogUnavailable::notEntitled();
        }

        return $this->missing ? null : new ProductImageUrl(self::URL, CarbonImmutable::now()->addMinutes(5), $size, 'v1');
    }

    public function open(int|string $productId, ProductImageSize $size): ?ProductImageFile
    {
        return null;
    }
}
