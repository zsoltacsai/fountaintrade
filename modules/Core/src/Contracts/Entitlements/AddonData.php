<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Entitlements;

use FountainTrade\Core\Contracts\Money\Currency;
use FountainTrade\Core\Contracts\Money\Money;
use InvalidArgumentException;

final readonly class AddonData
{
    /**
     * @param  array<string, Money>  $prices
     * @param  list<string>  $modules
     * @param  list<string>  $features
     * @param  array<string, int>  $limitBonuses
     * @param  array<string, array<string, int|null>>  $planLimits
     * @param  list<string>|null  $eligiblePlans
     */
    public function __construct(
        public int $id,
        public string $slug,
        public string $nameHu,
        public string $nameEn,
        public string $descriptionHu,
        public string $descriptionEn,
        public array $prices,
        public array $modules,
        public array $features,
        public array $limitBonuses,
        public array $planLimits,
        public ?array $eligiblePlans = null,
    ) {}

    public function priceFor(Currency|string $currency): Money
    {
        $resolved = $currency instanceof Currency ? $currency : Currency::of($currency);

        return $this->prices[$resolved->code] ?? throw new InvalidArgumentException(sprintf(
            'Addon [%s] has no configured price for currency [%s].',
            $this->slug,
            $resolved->code,
        ));
    }

    public function isEligibleFor(PlanSlug|string $plan): bool
    {
        $slug = $plan instanceof PlanSlug ? $plan->value : $plan;

        return $this->eligiblePlans === null || in_array($slug, $this->eligiblePlans, true);
    }

    /**
     * @return array<string, int|null>
     */
    public function limitsForPlan(PlanSlug|string $plan): array
    {
        $slug = $plan instanceof PlanSlug ? $plan->value : $plan;

        return $this->planLimits[$slug] ?? [];
    }
}
