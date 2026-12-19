<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsFeeds\Tests;

use FountainTrade\Catalog\Contracts\ProductData;
use FountainTrade\Catalog\Contracts\ProductType;
use FountainTrade\ChannelsFeeds\Models\FeedProfile;
use FountainTrade\ChannelsFeeds\Services\FeedItemFactory;
use FountainTrade\Core\Contracts\Money\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class FeedItemFactoryTest extends TestCase
{
    private function profile(string $currency = 'HUF'): FeedProfile
    {
        return (new FeedProfile)->forceFill([
            'currency_code' => $currency,
            'link_template' => 'https://shop.example.com/p/{sku}',
            'image_template' => 'https://cdn.example.com/i/{sku}.jpg',
            'only_in_stock' => false,
        ]);
    }

    /**
     * @return iterable<string, array{int, int, int}>
     */
    public static function conversions(): iterable
    {
        yield 'exact' => [100000, 2700, 127000];
        yield 'rounds down below half' => [1005, 2700, 1276];
        yield 'rounds up from half' => [1010, 2700, 1283];
        yield 'zero rate' => [999, 0, 999];
    }

    #[DataProvider('conversions')]
    public function test_a_net_price_becomes_gross_minor_units_half_up(int $net, int $basisPoints, int $expectedGross): void
    {
        $product = new ProductData(
            id: 1,
            tenantId: 1,
            sku: 'SKU',
            name: 'Product',
            type: ProductType::RawMaterial,
            description: null,
            active: true,
            salePriceNet: Money::ofMinor($net, 'HUF'),
            vatRateBasisPoints: $basisPoints,
        );

        $item = (new FeedItemFactory)->make($this->profile(), $product, true);

        $this->assertNotNull($item);
        $this->assertSame(Money::ofMinor($expectedGross, 'HUF')->majorAmount().' HUF', $item->price);
    }

    public function test_a_net_price_without_a_rate_is_not_published(): void
    {
        $product = new ProductData(1, 1, 'SKU', 'Product', ProductType::RawMaterial, null, true, salePriceNet: Money::ofMinor(1000, 'HUF'));

        $this->assertNull((new FeedItemFactory)->make($this->profile(), $product, true));
    }

    public function test_the_sku_is_url_encoded_into_the_templates_and_the_text_is_cleaned(): void
    {
        $product = new ProductData(1, 1, 'A B/1', "Name\u{0001}  with\ttabs", ProductType::RawMaterial, '<b>Bold</b> text', true, salePriceGross: Money::ofMinor(1000, 'HUF'));

        $item = (new FeedItemFactory)->make($this->profile(), $product, false);

        $this->assertNotNull($item);
        $this->assertSame('https://shop.example.com/p/A%20B%2F1', $item->link);
        $this->assertSame('https://cdn.example.com/i/A%20B%2F1.jpg', $item->imageLink);
        $this->assertSame('Name with tabs', $item->title);
        $this->assertSame('Bold text', $item->description);
        $this->assertFalse($item->inStock);
    }

    public function test_long_text_is_cut_to_the_limits(): void
    {
        $product = new ProductData(1, 1, 'SKU', str_repeat('é', 400), ProductType::RawMaterial, str_repeat('d', 6000), true, salePriceGross: Money::ofMinor(1000, 'HUF'));

        $item = (new FeedItemFactory)->make($this->profile(), $product, true);

        $this->assertNotNull($item);
        $this->assertSame(FeedItemFactory::TITLE_LIMIT, mb_strlen($item->title));
        $this->assertSame(FeedItemFactory::DESCRIPTION_LIMIT, mb_strlen($item->description));
    }
}
