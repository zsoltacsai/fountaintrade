<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Prices;

use FountainTrade\Billing\Contracts\BillingCycle;
use FountainTrade\Billing\Models\Price;
use FountainTrade\Core\Contracts\Entitlements\AddonData;
use FountainTrade\Core\Contracts\Entitlements\PlanData;
use FountainTrade\Core\Contracts\Entitlements\PlanRepository;
use FountainTrade\Core\Contracts\Money\Money;

final readonly class PriceMatrix
{
    public function __construct(
        private PlanRepository $plans,
        private PriceList $prices,
    ) {}

    /**
     * @return list<array{key: string, type: string, slug: string, name_hu: string, name_en: string}>
     */
    public function items(): array
    {
        return [
            ...array_map(static fn (PlanData $plan): array => [
                'key' => Price::TYPE_PLAN.':'.$plan->slug,
                'type' => Price::TYPE_PLAN,
                'slug' => $plan->slug,
                'name_hu' => $plan->nameHu,
                'name_en' => $plan->nameEn,
            ], $this->plans->all()),
            ...array_map(static fn (AddonData $addon): array => [
                'key' => Price::TYPE_ADDON.':'.$addon->slug,
                'type' => Price::TYPE_ADDON,
                'slug' => $addon->slug,
                'name_hu' => $addon->nameHu,
                'name_en' => $addon->nameEn,
            ], $this->plans->allAddons()),
        ];
    }

    /**
     * @return list<string>
     */
    public function currencies(): array
    {
        $currencies = Price::query()->distinct()->orderBy('currency')->pluck('currency')->all();

        return array_values(array_map(strval(...), $currencies));
    }

    /**
     * @return array<string, array<string, array<string, string>>>
     */
    public function activeMajorAmounts(): array
    {
        $version = $this->prices->activeVersion();

        if ($version === null) {
            return [];
        }

        $book = $this->prices->version($version);
        $matrix = [];

        foreach ($this->items() as $item) {
            foreach ($this->currencies() as $currency) {
                foreach (BillingCycle::cases() as $cycle) {
                    $money = $book->amount($item['type'], $item['slug'], $currency, $cycle);

                    if ($money instanceof Money) {
                        $matrix[$item['key']][$currency][$cycle->value] = $money->majorAmount();
                    }
                }
            }
        }

        return $matrix;
    }
}
