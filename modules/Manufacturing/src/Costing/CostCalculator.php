<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Costing;

use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantDirectory;
use FountainTrade\Manufacturing\Models\Bom;
use FountainTrade\Manufacturing\Models\BomOutput;
use FountainTrade\Manufacturing\Settings\SettingsStore;
use FountainTrade\Manufacturing\Support\ModuleGate;
use FountainTrade\Manufacturing\Support\Quantity;

final readonly class CostCalculator
{
    public const string FLAG = 'manufacturing.costing';

    public const int RULE_VERSION = 1;

    public function __construct(
        private ComponentCostSource $prices,
        private SettingsStore $settings,
        private TenantContext $tenantContext,
        private TenantDirectory $tenants,
        private ModuleGate $gate,
    ) {}

    public function currencyCode(): string
    {
        $tenantId = (int) ($this->tenantContext->currentTenantId() ?? 0);

        return ($tenantId > 0 ? $this->tenants->find($tenantId) : null)?->summary->currencyCode ?? 'HUF';
    }

    /**
     * @param  list<array{product_id: int, quantity: int}>  $consumption
     * @param  array<int, int>  $byProducts
     */
    public function forCompletion(?Bom $bom, array $consumption, array $byProducts, int $good, int $scrap, ?BookedCosts $booked = null): CostBreakdown
    {
        $this->gate->assert(self::FLAG);
        $booked ??= new BookedCosts;
        $currency = $this->currencyCode();
        [$material, $incomplete] = $this->material($consumption, $currency);
        [$cumulativeLabor, $cumulativeOverhead] = $this->conversion($bom, $booked->units + $good + $scrap, $booked->laborRate, $booked->overheadRate);
        $labor = max(0, $cumulativeLabor - $booked->labor);
        $overhead = max(0, $cumulativeOverhead - $booked->overhead);
        $incomplete = $incomplete || $booked->hasUncostedUnits;
        $total = $material + $labor + $overhead;
        $cumulativeTotal = $booked->material + $booked->labor + $booked->overhead + $total;
        $credit = $this->credit($bom, $this->receivedKeys($byProducts, $booked->receivedByProducts), $cumulativeTotal) - $booked->credit;
        $unitCost = $good > 0 ? bcdiv(bcmul((string) ($total - $credit), '1000'), (string) $good, 4) : null;

        return new CostBreakdown($currency, $material, $labor, $overhead, $credit, $unitCost, $incomplete, ComponentCostSource::SOURCE, self::RULE_VERSION);
    }

    /**
     * @param  list<array{product_id: int, quantity: int}>  $consumption
     * @return array{0: int, 1: bool}
     */
    private function material(array $consumption, string $currency): array
    {
        $costs = $this->prices->unitCosts(array_map(static fn (array $item): int => $item['product_id'], $consumption));
        $total = 0;
        $incomplete = false;

        foreach ($consumption as $item) {
            $cost = $costs[$item['product_id']] ?? null;

            if ($cost === null || $cost->currencyCode !== $currency) {
                $incomplete = true;

                continue;
            }

            $incomplete = $incomplete || $cost->incomplete;

            $total += $this->round(bcdiv(bcmul($cost->amount, (string) $item['quantity'], 4), '1000', 6));
        }

        return [$total, $incomplete];
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function conversion(?Bom $bom, int $units, ?int $laborRate, ?int $overheadRate): array
    {
        if ($bom === null) {
            return [0, 0];
        }

        $settings = $this->settings->current();
        $minutes = (string) ($bom->labor_minutes ?? 0);
        $output = (string) Quantity::toMillis($bom->output_quantity);
        $labor = bcadd(bcdiv(bcmul($minutes, (string) ($laborRate ?? $settings->laborRatePerHour)), '60', 6), (string) ($bom->labor_cost_fixed ?? 0), 6);
        $overhead = bcadd(bcdiv(bcmul($minutes, (string) ($overheadRate ?? $settings->overheadRatePerHour)), '60', 6), (string) ($bom->overhead_cost_fixed ?? 0), 6);

        return [
            $this->round(bcdiv(bcmul($labor, (string) $units, 6), $output, 6)),
            $this->round(bcdiv(bcmul($overhead, (string) $units, 6), $output, 6)),
        ];
    }

    /**
     * @param  array<int, int>  $byProducts
     */
    private function credit(?Bom $bom, array $byProducts, int $total): int
    {
        if ($bom === null || $byProducts === []) {
            return 0;
        }

        $basisPoints = BomOutput::query()->where('bom_id', $bom->id)->whereIn('product_id', array_keys(array_filter($byProducts, static fn (int $quantity): bool => $quantity > 0)))->sum('cost_share_basis_points');

        return min($total, $this->round(bcdiv(bcmul((string) $total, (string) (int) $basisPoints), '10000', 6)));
    }

    /**
     * @param  array<int, int>  $current
     * @param  array<int, int>  $received
     * @return array<int, int>
     */
    private function receivedKeys(array $current, array $received): array
    {
        $result = $received;

        foreach ($current as $productId => $quantity) {
            $result[$productId] = ($result[$productId] ?? 0) + $quantity;
        }

        return $result;
    }

    /**
     * @param  numeric-string  $value
     */
    private function round(string $value): int
    {
        return (int) bcadd($value, '0.5', 0);
    }
}
