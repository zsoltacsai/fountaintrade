<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Costing;

final readonly class ComponentUnitCost
{
    /**
     * @param  numeric-string  $amount
     */
    public function __construct(public string $amount, public string $currencyCode, public bool $incomplete = false) {}
}
