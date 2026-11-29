<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Entitlements;

use FountainTrade\Core\Contracts\Money\Currency;
use FountainTrade\Core\Contracts\Money\Money;
use InvalidArgumentException;

final readonly class PlanData
{
    /**
     * @param  array<string, Money>  $prices
     * @param  array<string, int|null>  $defaultLimits
     * @param  list<string>  $defaultModules
     * @param  list<string>  $defaultFeatures
     * @param  list<string>  $includedAddons
     */
    public function __construct(
        public int $id,
        public string $slug,
        public string $nameHu,
        public string $nameEn,
        public string $descriptionHu,
        public string $descriptionEn,
        public bool $isPublic,
        public int $sortOrder,
        public array $prices,
        public array $defaultLimits,
        public array $defaultModules,
        public array $defaultFeatures,
        public array $includedAddons = [],
    ) {}

    public function priceFor(Currency|string $currency): Money
    {
        $resolved = $currency instanceof Currency ? $currency : Currency::of($currency);

        return $this->prices[$resolved->code] ?? throw new InvalidArgumentException(sprintf(
            'Plan [%s] has no configured price for currency [%s].',
            $this->slug,
            $resolved->code,
        ));
    }
}
