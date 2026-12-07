<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Prices;

use FountainTrade\Billing\Contracts\BillingCycle;
use FountainTrade\Billing\Models\Price;
use FountainTrade\Core\Contracts\Entitlements\PlanRepository;
use FountainTrade\Core\Contracts\Money\Money;

final readonly class InitialPriceSeeder
{
    /**
     * @var array<string, array<string, string>>
     */
    private const array YEARLY_MAJOR = [
        'plan:start' => ['HUF' => '39900', 'EUR' => '109', 'GBP' => '99', 'USD' => '119'],
        'plan:business' => ['HUF' => '79900', 'EUR' => '199', 'GBP' => '179', 'USD' => '219'],
        'plan:premium' => ['HUF' => '149900', 'EUR' => '399', 'GBP' => '349', 'USD' => '429'],
        'plan:friend' => ['HUF' => '0', 'EUR' => '0', 'GBP' => '0', 'USD' => '0'],
        'addon:marketplace' => ['HUF' => '10000', 'EUR' => '30', 'GBP' => '30', 'USD' => '30'],
        'addon:ai' => ['HUF' => '10000', 'EUR' => '30', 'GBP' => '30', 'USD' => '30'],
    ];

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
            $yearly = self::YEARLY_MAJOR[$itemType.':'.$slug][$currency] ?? null;

            foreach (array_filter([
                BillingCycle::Monthly->value => $monthly->minorAmount(),
                BillingCycle::Yearly->value => $yearly === null ? null : Money::ofMajor($yearly, $currency)->minorAmount(),
            ], static fn (?int $minor): bool => $minor !== null) as $cycle => $minor) {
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
