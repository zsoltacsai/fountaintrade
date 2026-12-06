<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Prices;

use FountainTrade\Billing\Contracts\BillingCycle;
use FountainTrade\Billing\Models\Price;
use FountainTrade\Core\Contracts\Entitlements\PlanRepository;
use FountainTrade\Core\Contracts\Money\Money;

final readonly class InitialPriceSeeder
{
    public const int YEARLY_MONTHS_CHARGED = 10;

    public const int FIRST_VERSION = 1;

    public function __construct(private PlanRepository $plans) {}

    public function seed(): int
    {
        $created = 0;

        foreach ($this->plans->all() as $plan) {
            $created += $this->seedItem(Price::TYPE_PLAN, $plan->slug, $plan->prices);
        }

        foreach ($this->plans->allAddons() as $addon) {
            $created += $this->seedItem(Price::TYPE_ADDON, $addon->slug, $addon->prices);
        }

        return $created;
    }

    /**
     * @param  array<string, Money>  $monthlyPrices
     */
    private function seedItem(string $itemType, string $slug, array $monthlyPrices): int
    {
        $created = 0;

        foreach ($monthlyPrices as $currency => $monthly) {
            foreach ([
                BillingCycle::Monthly->value => $monthly->minorAmount(),
                BillingCycle::Yearly->value => $monthly->minorAmount() * self::YEARLY_MONTHS_CHARGED,
            ] as $cycle => $minor) {
                $price = Price::query()->firstOrCreate(
                    [
                        'item_type' => $itemType,
                        'item_slug' => $slug,
                        'currency' => $currency,
                        'cycle' => $cycle,
                        'price_version' => self::FIRST_VERSION,
                    ],
                    [
                        'amount_minor' => $minor,
                        'valid_from' => now(),
                        'status' => Price::STATUS_ACTIVE,
                    ],
                );

                $created += $price->wasRecentlyCreated ? 1 : 0;
            }
        }

        return $created;
    }
}
