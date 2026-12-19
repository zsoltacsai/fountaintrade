<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsFeeds\Services;

use Carbon\CarbonImmutable;
use FountainTrade\Catalog\Contracts\ProductCatalog;
use FountainTrade\ChannelsFeeds\InvalidFeedOperation;
use FountainTrade\ChannelsFeeds\Models\FeedPromotion;
use FountainTrade\Core\Contracts\Money\Money;
use Throwable;

final readonly class FeedPromotions
{
    public function __construct(
        private FeedGate $gate,
        private ProductCatalog $catalog,
        private FeedItemFactory $items,
    ) {}

    /**
     * @throws InvalidFeedOperation
     */
    public function set(int $productId, string $price, ?string $startsAt, ?string $endsAt): void
    {
        $tenantId = $this->gate->authorize(FeedGate::MANAGE);
        $product = $this->catalog->find($productId);

        if ($product === null) {
            throw InvalidFeedOperation::because('invalid_promotion_product');
        }

        $regular = $this->items->regularPrice($product);

        if ($regular === null) {
            throw InvalidFeedOperation::because('invalid_promotion');
        }

        try {
            $promo = Money::ofMajor(trim($price), $regular->currencyCode());
            $starts = $startsAt === null || $startsAt === '' ? null : CarbonImmutable::parse($startsAt);
            $ends = $endsAt === null || $endsAt === '' ? null : CarbonImmutable::parse($endsAt);
        } catch (Throwable) {
            throw InvalidFeedOperation::because('invalid_promotion');
        }

        if ($promo->minorAmount() <= 0 || $promo->minorAmount() >= $regular->minorAmount() || ($starts !== null && $ends !== null && $ends <= $starts)) {
            throw InvalidFeedOperation::because('invalid_promotion');
        }

        FeedPromotion::query()->updateOrCreate(
            ['tenant_id' => $tenantId, 'product_id' => $product->id],
            ['price_minor' => $promo->minorAmount(), 'currency_code' => $promo->currencyCode(), 'starts_at' => $starts, 'ends_at' => $ends],
        );
    }

    public function clear(int $productId): void
    {
        $tenantId = $this->gate->authorize(FeedGate::MANAGE);

        FeedPromotion::query()->where('tenant_id', $tenantId)->where('product_id', $productId)->delete();
    }

    /**
     * @param  list<int>  $productIds
     * @return array<int, FeedPromotion>
     */
    public function forProducts(array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }

        $promotions = [];

        foreach (FeedPromotion::query()->where('tenant_id', $this->gate->tenantId())->whereIn('product_id', $productIds)->get() as $promotion) {
            $promotions[$promotion->product_id] = $promotion;
        }

        return $promotions;
    }
}
