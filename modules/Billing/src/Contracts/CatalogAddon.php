<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Contracts;

use FountainTrade\Core\Contracts\Money\Money;

final readonly class CatalogAddon
{
    /**
     * @param  list<string>|null  $eligiblePlans  null: purchasable with every plan
     */
    public function __construct(
        public string $slug,
        public string $nameHu,
        public string $nameEn,
        public string $descriptionHu,
        public string $descriptionEn,
        public Money $monthly,
        public Money $yearly,
        public ?array $eligiblePlans = null,
    ) {}
}
