<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Sales;

use FountainTrade\Manufacturing\Contracts\AssemblableQuantity;
use FountainTrade\Manufacturing\Contracts\BomDirectory;
use FountainTrade\Manufacturing\Contracts\BomFulfilment;
use FountainTrade\Manufacturing\Support\FreeStock;
use FountainTrade\Manufacturing\Support\ModuleGate;
use FountainTrade\Manufacturing\Support\Quantity;
use FountainTrade\Manufacturing\Support\TenantClock;

final readonly class EloquentAssemblableQuantity implements AssemblableQuantity
{
    private const int MAX_MILLIS = 999_999_999_999;

    public function __construct(private BomDirectory $boms, private FreeStock $stock, private ModuleGate $gate, private TenantClock $clock) {}

    public function for(int $productId, int $locationId): ?string
    {
        if (! $this->gate->enabled(EloquentSaleComponentResolver::FLAG)) {
            return null;
        }

        $today = $this->clock->today();
        $bom = $this->boms->activeFor($productId, $today);

        if ($bom === null || $bom->fulfilment !== BomFulfilment::AssembleOnSale) {
            return null;
        }

        $free = $this->stock->millis($locationId, array_map(static fn ($line): int => $line->componentProductId, $bom->lines), $today);
        $output = Quantity::toMillis($bom->outputQuantity);
        $assemblable = self::MAX_MILLIS;

        foreach ($bom->lines as $line) {
            $perOutput = bcmul((string) Quantity::toMillis($line->quantity), (string) (10_000 + $line->lossBasisPoints));
            $fit = (int) bcdiv(bcmul(bcmul((string) $free[$line->componentProductId], (string) $output), '10000'), $perOutput, 0);
            $assemblable = min($assemblable, $fit);
        }

        return Quantity::fromMillis(max(0, $assemblable));
    }
}
