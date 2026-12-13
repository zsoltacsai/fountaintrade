<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Sales;

use Carbon\CarbonImmutable;
use FountainTrade\Manufacturing\Contracts\BomDirectory;
use FountainTrade\Manufacturing\Contracts\BomFulfilment;
use FountainTrade\Manufacturing\Contracts\InvalidProduction;
use FountainTrade\Manufacturing\Contracts\SaleComponentLine;
use FountainTrade\Manufacturing\Contracts\SaleComponentResolver;
use FountainTrade\Manufacturing\Support\ModuleGate;
use FountainTrade\Manufacturing\Support\Quantity;
use FountainTrade\Manufacturing\Support\Requirement;

final readonly class EloquentSaleComponentResolver implements SaleComponentResolver
{
    public const string FLAG = 'manufacturing.sale-consumption';

    public function __construct(private BomDirectory $boms, private ModuleGate $gate) {}

    public function resolve(int $productId, string $quantity, ?CarbonImmutable $on = null): ?array
    {
        if (! $this->gate->enabled(self::FLAG)) {
            return null;
        }

        $sold = Quantity::toMillis($quantity);

        if ($sold <= 0) {
            throw InvalidProduction::invalidQuantity($quantity);
        }

        $bom = $this->boms->activeFor($productId, $on);

        if ($bom === null || $bom->fulfilment !== BomFulfilment::AssembleOnSale) {
            return null;
        }

        $output = Quantity::toMillis($bom->outputQuantity);
        $lines = [];

        foreach ($bom->lines as $line) {
            $lines[] = new SaleComponentLine($line->componentProductId, Quantity::fromMillis(Requirement::grossMillis(Quantity::toMillis($line->quantity), $sold, $output, $line->lossBasisPoints)));
        }

        return $lines;
    }
}
