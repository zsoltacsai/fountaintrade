<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Stock;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use FountainTrade\Inventory\Contracts\LocationDirectory;
use FountainTrade\Inventory\Contracts\LowStockItem;
use FountainTrade\Inventory\Contracts\LowStockMonitor;
use FountainTrade\Inventory\Contracts\StockLedger;
use FountainTrade\Inventory\Contracts\StockLevelData;
use FountainTrade\Inventory\Contracts\StockMovementData;
use FountainTrade\Inventory\Contracts\StockMovementReason;

final readonly class StockAnalyzer
{
    private const int SCALE = 3;

    private const int URGENT_LIMIT = 50;

    public function __construct(
        private LocationDirectory $locations,
        private StockLedger $ledger,
        private LowStockMonitor $monitor,
        private StockThresholds $thresholds,
    ) {}

    /**
     * @throws MissingTenantContext
     */
    public function analyze(?CarbonImmutable $now = null): StockAnalysis
    {
        $now ??= CarbonImmutable::now();
        $findings = [];
        [$pairs, $seen] = $this->pairs();

        foreach ($pairs as $level) {
            $history = $this->ledger->history($level->locationId, $level->productId, $this->thresholds->historyLimit);

            foreach ($this->pairFindings($level, $history, $now) as $finding) {
                $findings[$finding->key()] = $finding;
            }
        }

        foreach ($this->monitor->mostUrgent(self::URGENT_LIMIT)->items as $item) {
            $finding = $this->reorder($item);

            if ($finding instanceof StockFinding) {
                $findings[$finding->key()] = $finding;
            }
        }

        $sorted = array_values($findings);
        usort($sorted, $this->order(...));

        return new StockAnalysis(
            array_slice($sorted, 0, $this->thresholds->maxFindings),
            count($pairs),
            $seen > count($pairs) || count($sorted) > $this->thresholds->maxFindings,
            $now,
        );
    }

    /**
     * @return array{0: list<StockLevelData>, 1: int}
     */
    private function pairs(): array
    {
        $limit = $this->thresholds->maxPairs;
        $negative = [];
        $lowest = [];
        $highest = [];
        $seen = 0;

        foreach ($this->locations->all() as $location) {
            if (! $location->active) {
                continue;
            }

            foreach ($this->ledger->levelsAt($location->id) as $level) {
                if (Decimal::compare($level->quantity, '0', self::SCALE) === 0) {
                    continue;
                }

                $seen++;

                if (Decimal::compare($level->quantity, '0', self::SCALE) < 0) {
                    $negative[] = $level;
                } else {
                    $lowest[] = $level;
                    $highest[] = $level;
                }
            }

            $negative = $this->smallest($negative, $limit);
            $lowest = $this->smallest($lowest, $limit);
            $highest = array_reverse($this->smallest($highest, $limit, true));
        }

        $picked = $negative;
        $low = 0;
        $high = count($highest) - 1;
        $fromLow = true;
        $taken = [];

        while (count($picked) < $limit && ($fromLow ? $low < count($lowest) : $high >= 0)) {
            $level = $fromLow ? $lowest[$low++] : $highest[$high--];
            $key = $level->locationId.':'.$level->productId;

            if (! isset($taken[$key])) {
                $taken[$key] = true;
                $picked[] = $level;
            }

            $fromLow = ! $fromLow;
        }

        return [$picked, $seen];
    }

    /**
     * @param  list<StockLevelData>  $levels
     * @return list<StockLevelData>
     */
    private function smallest(array $levels, int $limit, bool $largest = false): array
    {
        usort($levels, fn (StockLevelData $a, StockLevelData $b): int => (Decimal::compare($a->quantity, $b->quantity, self::SCALE) * ($largest ? -1 : 1)) ?: $a->productId <=> $b->productId ?: $a->locationId <=> $b->locationId);

        return array_slice($levels, 0, $limit);
    }

    /**
     * @param  list<StockMovementData>  $history  newest first
     * @return list<StockFinding>
     */
    private function pairFindings(StockLevelData $level, array $history, CarbonImmutable $now): array
    {
        $findings = [];
        $current = $level->quantity;

        if (Decimal::compare($current, '0', self::SCALE) < 0) {
            $findings[] = $this->finding(FindingKind::NegativeStock, FindingSeverity::Critical, $level, ['quantity' => $this->quantity($current)]);
        }

        $windowStart = $now->subDays($this->thresholds->windowDays);
        $oldest = $history === [] ? null : $history[array_key_last($history)];
        $partial = false;
        $effectiveStart = $windowStart;

        if ($oldest instanceof StockMovementData && count($history) >= $this->thresholds->historyLimit && $oldest->occurredAt->greaterThan($windowStart)) {
            $partial = true;
            $effectiveStart = $oldest->occurredAt;
        }

        $days = $partial ? max(1, (int) ceil($effectiveStart->diffInSeconds($now, true) / 86400)) : $this->thresholds->windowDays;

        $window = array_values(array_filter($history, static fn (StockMovementData $movement): bool => $movement->occurredAt->greaterThanOrEqualTo($effectiveStart)));

        if (Decimal::compare($current, '0', self::SCALE) >= 0) {
            $negative = array_values(array_filter($window, static fn (StockMovementData $movement): bool => $movement->resultedNegative));

            if ($negative !== []) {
                $findings[] = $this->finding(FindingKind::WentNegative, FindingSeverity::Warning, $level, ['movement_id' => $negative[0]->id, 'quantity' => $this->quantity($current)]);
            }
        }

        $jump = $this->jump($window);

        if ($jump !== null) {
            $findings[] = $this->finding(FindingKind::JumpingStock, FindingSeverity::Warning, $level, $jump);
        }

        if (Decimal::compare($current, '0', self::SCALE) > 0) {
            array_push($findings, ...$this->depletion($level, $window, $days, $now));

            $dead = $this->dead($level, $history, $now);

            if ($dead !== null) {
                $findings[] = $dead;
            }
        }

        return $findings;
    }

    /**
     * @param  list<StockMovementData>  $window
     * @return list<StockFinding>
     */
    private function depletion(StockLevelData $level, array $window, int $days, CarbonImmutable $now): array
    {
        $total = $this->outflow($window, null);

        if (Decimal::compare($total, '0', self::SCALE) <= 0) {
            return [];
        }

        $findings = [];
        $daily = Decimal::divide($total, (string) $days, self::SCALE);

        if (Decimal::compare($daily, '0', self::SCALE) <= 0) {
            return [];
        }

        $cover = Decimal::divide($level->quantity, $daily, 1);

        if (Decimal::compare($cover, (string) $this->thresholds->soonOutDays, 1) <= 0) {
            $findings[] = $this->finding(
                FindingKind::SoonOutOfStock,
                Decimal::compare($cover, (string) $this->thresholds->criticalOutDays, 1) <= 0 ? FindingSeverity::Critical : FindingSeverity::Warning,
                $level,
                ['quantity' => $this->quantity($level->quantity), 'average_daily_outflow' => $daily, 'days_of_cover' => $cover],
            );
        }

        if ($days <= $this->thresholds->recentDays) {
            return $findings;
        }

        $recentStart = $now->subDays($this->thresholds->recentDays);
        $recent = $this->outflow($window, $recentStart);
        $earlier = Decimal::subtract($total, $recent, self::SCALE);
        $recentRate = Decimal::divide($recent, (string) $this->thresholds->recentDays, self::SCALE);
        $earlierRate = Decimal::divide($earlier, (string) ($days - $this->thresholds->recentDays), self::SCALE);

        if (
            Decimal::compare($earlierRate, '0', self::SCALE) > 0
            && Decimal::compare($recentRate, Decimal::multiply($earlierRate, $this->thresholds->depletionFactor, self::SCALE), self::SCALE) >= 0
            && Decimal::compare(Decimal::divide($level->quantity, $recentRate, 1), (string) $this->thresholds->windowDays, 1) <= 0
        ) {
            $findings[] = $this->finding(
                FindingKind::FastDepletion,
                FindingSeverity::Warning,
                $level,
                [
                    'quantity' => $this->quantity($level->quantity),
                    'recent_daily_outflow' => $recentRate,
                    'earlier_daily_outflow' => $earlierRate,
                    'days_of_cover' => Decimal::divide($level->quantity, $recentRate, 1),
                ],
            );
        }

        return $findings;
    }

    /**
     * @param  list<StockMovementData>  $window
     */
    private function outflow(array $window, ?CarbonImmutable $since): string
    {
        $total = '0';

        foreach ($window as $movement) {
            if (! $this->consumes($movement->reason) || Decimal::compare($movement->quantity, '0', self::SCALE) >= 0) {
                continue;
            }

            if ($since instanceof CarbonImmutable && $movement->occurredAt->lessThan($since)) {
                continue;
            }

            $total = Decimal::add($total, $this->absolute($movement->quantity), self::SCALE);
        }

        return $total;
    }

    private function consumes(StockMovementReason $reason): bool
    {
        return in_array($reason, [StockMovementReason::Issue, StockMovementReason::ChannelSale, StockMovementReason::ProductionConsumption], true);
    }

    /**
     * @param  list<StockMovementData>  $window
     * @return array<string, string|int>|null
     */
    private function jump(array $window): ?array
    {
        if (count($window) < $this->thresholds->jumpMinMovements) {
            return null;
        }

        $sizes = array_map(fn (StockMovementData $movement): string => $this->absolute($movement->quantity), $window);
        usort($sizes, fn (string $a, string $b): int => Decimal::compare($a, $b, self::SCALE));
        $count = count($sizes);
        $typical = $count % 2 === 1
            ? $sizes[intdiv($count, 2)]
            : Decimal::divide(Decimal::add($sizes[intdiv($count, 2) - 1], $sizes[intdiv($count, 2)], self::SCALE), '2', self::SCALE);

        if (Decimal::compare($typical, '0', self::SCALE) <= 0) {
            return null;
        }

        $largest = null;

        foreach ($window as $movement) {
            if ($largest === null || Decimal::compare($this->absolute($movement->quantity), $this->absolute($largest->quantity), self::SCALE) > 0) {
                $largest = $movement;
            }
        }

        if (! $largest instanceof StockMovementData || Decimal::compare($this->absolute($largest->quantity), Decimal::multiply($typical, $this->thresholds->jumpFactor, self::SCALE), self::SCALE) < 0) {
            return null;
        }

        return [
            'movement_id' => $largest->id,
            'movement_reason' => $largest->reason->value,
            'movement_quantity' => $this->quantity($largest->quantity),
            'typical_quantity' => $typical,
        ];
    }

    /**
     * @param  list<StockMovementData>  $history  newest first
     */
    private function dead(StockLevelData $level, array $history, CarbonImmutable $now): ?StockFinding
    {
        $cutoff = $now->subDays($this->thresholds->deadStockDays);
        $latest = $history[0] ?? null;

        if ($latest instanceof StockMovementData && $latest->occurredAt->greaterThan($cutoff)) {
            return null;
        }

        $metrics = ['quantity' => $this->quantity($level->quantity)];

        if ($latest instanceof StockMovementData) {
            $metrics['days_since_last_movement'] = (int) floor($latest->occurredAt->diffInSeconds($now, true) / 86400);
        }

        return $this->finding(FindingKind::DeadStock, FindingSeverity::Info, $level, $metrics);
    }

    private function reorder(LowStockItem $item): ?StockFinding
    {
        $suggested = Decimal::add($item->shortage, Decimal::multiply($item->averageDailyOutflow ?? '0', (string) $this->thresholds->reorderDays, self::SCALE), self::SCALE);

        if (Decimal::compare($suggested, '0', self::SCALE) <= 0) {
            return null;
        }

        $metrics = [
            'quantity' => $this->quantity($item->quantity),
            'min_quantity' => $this->quantity($item->minQuantity),
            'shortage' => $this->quantity($item->shortage),
            'suggested_quantity' => $suggested,
        ];

        if ($item->daysOfCover !== null) {
            $metrics['days_of_cover'] = number_format($item->daysOfCover, 1, '.', '');
        }

        return new StockFinding(
            FindingKind::ReorderSuggestion,
            Decimal::compare($item->quantity, '0', self::SCALE) <= 0 ? FindingSeverity::Critical : FindingSeverity::Warning,
            $item->locationId,
            $item->productId,
            $metrics,
        );
    }

    /**
     * @param  array<string, string|int>  $metrics
     */
    private function finding(FindingKind $kind, FindingSeverity $severity, StockLevelData $level, array $metrics): StockFinding
    {
        return new StockFinding($kind, $severity, $level->locationId, $level->productId, $metrics);
    }

    private function order(StockFinding $a, StockFinding $b): int
    {
        return [$b->severity->rank(), $this->kindRank($a->kind), $a->productId, $a->locationId]
            <=> [$a->severity->rank(), $this->kindRank($b->kind), $b->productId, $b->locationId];
    }

    private function kindRank(FindingKind $kind): int
    {
        return (int) array_search($kind, FindingKind::cases(), true);
    }

    private function absolute(string $quantity): string
    {
        return ltrim($quantity, '-+');
    }

    private function quantity(string $quantity): string
    {
        return Decimal::add($quantity, '0', self::SCALE);
    }
}
