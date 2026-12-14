<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use FountainTrade\Channels\Models\Connection;
use FountainTrade\Inventory\Contracts\StockLevelReader;
use Illuminate\Support\Facades\DB;

final readonly class OutboundQuantity
{
    public function __construct(private StockLevelReader $levels, private OpenOrderDeductions $deductions) {}

    /**
     * @return list<int>
     */
    public function locationIds(Connection $connection): array
    {
        return array_values(array_map('intval', DB::table('channels_connection_locations')
            ->where('tenant_id', $connection->tenant_id)
            ->where('connection_id', $connection->id)
            ->orderBy('location_id')
            ->pluck('location_id')
            ->all()));
    }

    /**
     * @param  list<int>  $productIds
     * @return array<int, string>
     */
    public function forProducts(Connection $connection, array $productIds, bool $integer): array
    {
        $locationIds = $this->locationIds($connection);

        if ($locationIds === [] || $productIds === []) {
            return [];
        }

        $settings = OutboundSettingsData::of($connection, $locationIds);
        $totals = array_fill_keys($productIds, BigDecimal::zero());

        foreach ($this->levels->levelsFor($productIds, $locationIds) as $level) {
            if (isset($totals[$level->productId])) {
                $totals[$level->productId] = $totals[$level->productId]->plus($level->quantity);
            }
        }

        $open = $this->deductions->quantitiesFor($productIds);
        $result = [];

        foreach ($totals as $productId => $total) {
            $available = $total->minus($open[$productId] ?? '0');
            $reserve = $settings->reserveMode === OutboundSettingsData::PERCENT
                ? $available->multipliedBy($settings->reserve)->dividedBy(100, 6, RoundingMode::Up)
                : BigDecimal::of($settings->reserve);
            $net = $available->minus($reserve);

            if ($net->isNegative()) {
                $net = BigDecimal::zero();
            }

            $result[$productId] = $integer
                ? (string) $net->toScale(0, RoundingMode::Down)
                : $this->plain($net);
        }

        return $result;
    }

    private function plain(BigDecimal $value): string
    {
        $text = (string) $value->toScale(3, RoundingMode::Down);

        return str_contains($text, '.') ? rtrim(rtrim($text, '0'), '.') : $text;
    }
}
