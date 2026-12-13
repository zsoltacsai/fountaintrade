<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Support;

use Carbon\CarbonImmutable;
use FountainTrade\Inventory\Contracts\StockLedger;
use FountainTrade\Inventory\Contracts\StockLots;

final readonly class FreeStock
{
    public function __construct(private StockLedger $ledger, private StockLots $lots) {}

    /**
     * @param  list<int>  $productIds
     * @return array<int, int>
     */
    public function millis(int $locationId, array $productIds, CarbonImmutable $today): array
    {
        $onHand = [];

        foreach ($this->ledger->levelsAt($locationId) as $level) {
            $onHand[$level->productId] = Quantity::toMillis($level->quantity);
        }

        $free = [];

        foreach ($productIds as $productId) {
            $stock = $onHand[$productId] ?? 0;
            $free[$productId] = max(0, $stock - ($stock > 0 ? $this->expired($locationId, $productId, $today) : 0));
        }

        return $free;
    }

    private function expired(int $locationId, int $productId, CarbonImmutable $today): int
    {
        $total = 0;

        foreach ($this->lots->forProduct($locationId, $productId) as $lot) {
            if ($lot->expiresOn !== null && $lot->expiresOn < $today->toDateString()) {
                $total += Quantity::toMillis($lot->quantity);
            }
        }

        return $total;
    }
}
