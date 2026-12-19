<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsFeeds\Services;

use Brick\Math\BigInteger;
use Brick\Math\RoundingMode;
use FountainTrade\Catalog\Contracts\ProductData;
use FountainTrade\ChannelsFeeds\Models\FeedProfile;
use FountainTrade\Core\Contracts\Money\Money;

final readonly class FeedItemFactory
{
    public const int ID_LIMIT = 50;

    public const int TITLE_LIMIT = 150;

    public const int DESCRIPTION_LIMIT = 5000;

    public function make(FeedProfile $profile, ProductData $product, bool $inStock): ?FeedItem
    {
        if (! $product->active || $product->archived || $product->sku === '' || mb_strlen($product->sku) > self::ID_LIMIT) {
            return null;
        }

        $price = $this->grossPrice($product, $profile->currency_code);

        if ($price === null) {
            return null;
        }

        if ($profile->only_in_stock && ! $inStock) {
            return null;
        }

        $title = FeedText::clean($product->name, self::TITLE_LIMIT);

        if ($title === '') {
            return null;
        }

        $description = FeedText::clean((string) $product->description, self::DESCRIPTION_LIMIT);
        $sku = rawurlencode($product->sku);

        return new FeedItem(
            id: $product->sku,
            title: $title,
            description: $description === '' ? $title : $description,
            link: str_replace('{sku}', $sku, $profile->link_template),
            imageLink: str_replace('{sku}', $sku, $profile->image_template),
            inStock: $inStock,
            price: $price->majorAmount().' '.$price->currencyCode(),
            gtin: $this->gtin($product),
        );
    }

    private function grossPrice(ProductData $product, string $currencyCode): ?Money
    {
        $price = $product->salePriceGross;

        if ($price === null && $product->salePriceNet !== null && $product->vatRateBasisPoints !== null) {
            $gross = BigInteger::of($product->salePriceNet->minorAmount())
                ->multipliedBy(10000 + $product->vatRateBasisPoints)
                ->plus(5000)
                ->dividedBy(10000, RoundingMode::Down)
                ->toInt();

            $price = Money::ofMinor($gross, $product->salePriceNet->currencyCode());
        }

        if ($price === null || $price->currencyCode() !== $currencyCode || $price->minorAmount() <= 0) {
            return null;
        }

        return $price;
    }

    private function gtin(ProductData $product): ?string
    {
        foreach ($product->barcodes() as $barcode) {
            if (preg_match('/^(?:\d{8}|\d{12,14})$/', $barcode) === 1) {
                return $barcode;
            }
        }

        return null;
    }
}
