<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsFeeds\Services;

use Brick\Math\BigInteger;
use Brick\Math\RoundingMode;
use FountainTrade\Catalog\Contracts\ProductCategoryData;
use FountainTrade\Catalog\Contracts\ProductData;
use FountainTrade\ChannelsFeeds\Models\FeedProfile;
use FountainTrade\ChannelsFeeds\Models\FeedPromotion;
use FountainTrade\Core\Contracts\Money\Money;

final readonly class FeedItemFactory
{
    public const int ID_LIMIT = 50;

    public const int TITLE_LIMIT = 150;

    public const int DESCRIPTION_LIMIT = 5000;

    public function diagnose(FeedProfile $profile, ProductData $product, bool $inStock, ?bool $hasCategoryPath = null, ?string $brand = null): FeedDiagnosis
    {
        $blockers = [];

        if (! $product->active || $product->archived) {
            $blockers[] = 'inactive';
        }

        if ($product->sku === '') {
            $blockers[] = 'sku_missing';
        } elseif (mb_strlen($product->sku) > self::ID_LIMIT) {
            $blockers[] = 'sku_too_long';
        }

        $problem = $this->priceProblem($product, $profile->currency_code);

        if ($problem !== null) {
            $blockers[] = $problem;
        }

        if ($profile->format === FeedProfiles::FORMAT_META_CSV && $brand === null && $this->gtin($product) === null) {
            $blockers[] = 'meta_needs_brand_or_gtin';
        }

        if ($profile->only_in_stock && ! $inStock) {
            $blockers[] = 'out_of_stock';
        }

        if (FeedText::clean($product->name, self::TITLE_LIMIT) === '') {
            $blockers[] = 'no_name';
        }

        if ($profile->format === FeedProfiles::FORMAT_PEPITA_XML) {
            $blockers = [...$blockers, ...$this->pepitaBlockers($product, $hasCategoryPath)];

            return new FeedDiagnosis($blockers, []);
        }

        return new FeedDiagnosis($blockers, $this->gtin($product) === null ? ['no_gtin'] : []);
    }

    /**
     * @param  list<ProductCategoryData>  $categories
     */
    public function make(FeedProfile $profile, ProductData $product, bool $inStock, ?string $brand = null, ?FeedPromotion $promotion = null, array $categories = []): ?FeedItem
    {
        if ($this->diagnose($profile, $product, $inStock, null, $brand)->blockers !== []) {
            return null;
        }

        $price = $this->grossPrice($product, $profile->currency_code);
        $title = FeedText::clean($product->name, self::TITLE_LIMIT);

        if ($price === null || $title === '') {
            return null;
        }

        $description = FeedText::clean((string) $product->description, self::DESCRIPTION_LIMIT);
        $sku = rawurlencode($product->sku);
        $sale = self::salePrice($promotion, $price);

        return new FeedItem(
            id: $product->sku,
            title: $title,
            description: $description === '' ? $title : $description,
            link: str_replace('{sku}', $sku, $profile->link_template),
            imageLink: str_replace('{sku}', $sku, $profile->image_template),
            inStock: $inStock,
            price: $price->majorAmount().' '.$price->currencyCode(),
            gtin: $this->gtin($product),
            brand: $brand,
            additionalImages: $this->additionalImages($profile, $sku),
            salePrice: $sale === null ? null : $sale->majorAmount().' '.$sale->currencyCode(),
            saleWindow: $sale === null ? null : self::saleWindow($promotion),
            productType: self::productType($categories),
        );
    }

    public function makePepita(FeedProfile $profile, FeedEntry $entry): ?PepitaItem
    {
        $product = $entry->product;

        if ($this->diagnose($profile, $product, $entry->inStock, $entry->categories !== [], $entry->brand)->blockers !== []) {
            return null;
        }

        $price = $this->grossPrice($product, $profile->currency_code);
        $name = FeedText::clean($product->name, self::TITLE_LIMIT);
        $description = FeedText::clean((string) $product->description, self::DESCRIPTION_LIMIT);

        if ($price === null || $name === '' || $description === '' || $product->vatRateBasisPoints === null || $entry->categories === []) {
            return null;
        }

        $sku = rawurlencode($product->sku);
        $quantity = $entry->quantity->toScale(0, RoundingMode::Down);
        $sale = self::salePrice($entry->promotion, $price);

        return new PepitaItem(
            id: self::pepitaId($product->id),
            lastModified: $product->updatedAt?->getTimestamp() ?? 0,
            gtin: $this->gtin($product),
            productNumber: $product->sku,
            name: $name,
            description: $description,
            brand: $entry->brand,
            currency: $price->currencyCode(),
            price: self::trimDecimals($price->majorAmount()),
            vatPercent: self::formatBasisPoints($product->vatRateBasisPoints),
            discountedPrice: $sale === null ? null : self::trimDecimals($sale->majorAmount()),
            categories: array_map(static fn (ProductCategoryData $category): array => ['id' => $category->id, 'name' => FeedText::clean($category->name, 200)], $entry->categories),
            imageUrl: FeedText::url(str_replace('{sku}', $sku, $profile->image_template)),
            additionalPhotos: $this->additionalImages($profile, $sku),
            productUrl: FeedText::url(str_replace('{sku}', $sku, $profile->link_template)),
            available: $entry->inStock,
            quantity: $quantity->isNegative() ? '0' : (string) $quantity,
            shippingDelayDays: $profile->shipping_delay_days,
        );
    }

    /**
     * @return list<string>
     */
    private function additionalImages(FeedProfile $profile, string $encodedSku): array
    {
        $template = $profile->additional_image_template;
        $images = [];

        if ($template === null || $template === '') {
            return $images;
        }

        for ($position = 1; $position <= $profile->additional_image_count; $position++) {
            $images[] = FeedText::url(str_replace(['{sku}', '{n}'], [$encodedSku, (string) $position], $template));
        }

        return $images;
    }

    /**
     * @param  list<ProductCategoryData>  $categories
     */
    private static function productType(array $categories): ?string
    {
        $names = array_values(array_filter(
            array_map(static fn (ProductCategoryData $category): string => FeedText::clean($category->name, 200), $categories),
            static fn (string $name): bool => $name !== '',
        ));

        return $names === [] ? null : implode(' > ', $names);
    }

    private static function salePrice(?FeedPromotion $promotion, Money $regular): ?Money
    {
        if ($promotion === null || $promotion->currency_code !== $regular->currencyCode() || $promotion->price_minor <= 0 || $promotion->price_minor >= $regular->minorAmount()) {
            return null;
        }

        return $promotion->price();
    }

    private static function saleWindow(?FeedPromotion $promotion): ?string
    {
        if ($promotion === null || $promotion->starts_at === null || $promotion->ends_at === null) {
            return null;
        }

        return $promotion->starts_at->format('Y-m-d\\TH:iP').'/'.$promotion->ends_at->format('Y-m-d\\TH:iP');
    }

    public static function pepitaId(int $productId): string
    {
        return 'vd-'.$productId;
    }

    public static function formatBasisPoints(int $basisPoints): string
    {
        $whole = intdiv($basisPoints, 100);
        $fraction = $basisPoints % 100;

        if ($fraction === 0) {
            return (string) $whole;
        }

        return $whole.'.'.rtrim(str_pad((string) $fraction, 2, '0', STR_PAD_LEFT), '0');
    }

    private static function trimDecimals(string $amount): string
    {
        return str_contains($amount, '.') ? rtrim(rtrim($amount, '0'), '.') : $amount;
    }

    /**
     * @return list<string>
     */
    private function pepitaBlockers(ProductData $product, ?bool $hasCategoryPath): array
    {
        $blockers = [];

        if (FeedText::clean((string) $product->description, self::DESCRIPTION_LIMIT) === '') {
            $blockers[] = 'pepita_missing_description';
        }

        if ($hasCategoryPath === null ? $product->categoryId === null : ! $hasCategoryPath) {
            $blockers[] = 'pepita_missing_category';
        }

        if ($product->vatRateBasisPoints === null || $product->vatRateBasisPoints < 0 || $product->vatRateBasisPoints > 10000) {
            $blockers[] = 'pepita_missing_vat';
        }

        return $blockers;
    }

    private function priceProblem(ProductData $product, string $currencyCode): ?string
    {
        $price = $this->resolvePrice($product);

        if ($price === null) {
            return 'no_price';
        }

        if ($price->currencyCode() !== $currencyCode) {
            return 'wrong_currency';
        }

        return $price->minorAmount() <= 0 ? 'bad_price' : null;
    }

    public function regularPrice(ProductData $product): ?Money
    {
        return $this->resolvePrice($product);
    }

    private function grossPrice(ProductData $product, string $currencyCode): ?Money
    {
        $price = $this->resolvePrice($product);

        if ($price === null || $price->currencyCode() !== $currencyCode || $price->minorAmount() <= 0) {
            return null;
        }

        return $price;
    }

    private function resolvePrice(ProductData $product): ?Money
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
