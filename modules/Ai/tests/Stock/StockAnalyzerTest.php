<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Tests\Stock;

use Carbon\CarbonImmutable;
use FountainTrade\Ai\Stock\FindingKind;
use FountainTrade\Ai\Stock\FindingSeverity;
use FountainTrade\Ai\Stock\StockAnalysis;
use FountainTrade\Ai\Stock\StockAnalyzer;
use FountainTrade\Ai\Stock\StockFinding;
use FountainTrade\Ai\Stock\StockThresholds;
use FountainTrade\Ai\Tests\Support\InMemoryStock;
use FountainTrade\Inventory\Contracts\LowStockItem;
use FountainTrade\Inventory\Contracts\StockMovementReason;
use PHPUnit\Framework\TestCase;

final class StockAnalyzerTest extends TestCase
{
    private CarbonImmutable $now;

    protected function setUp(): void
    {
        parent::setUp();

        $this->now = CarbonImmutable::parse('2026-12-19 12:00:00');
    }

    private function stock(): InMemoryStock
    {
        return (new InMemoryStock)->location(1);
    }

    private function analyze(InMemoryStock $stock, ?StockThresholds $thresholds = null): StockAnalysis
    {
        return (new StockAnalyzer($stock, $stock, $stock, $thresholds ?? new StockThresholds))->analyze($this->now);
    }

    private function find(StockAnalysis $analysis, FindingKind $kind, int $product = 1): ?StockFinding
    {
        foreach ($analysis->findings as $finding) {
            if ($finding->kind === $kind && $finding->productId === $product) {
                return $finding;
            }
        }

        return null;
    }

    private function issues(InMemoryStock $stock, int $product, int $count, string $quantity, int $firstDaysAgo, int $everyDays = 1): void
    {
        for ($i = 0; $i < $count; $i++) {
            $stock->withMovement(1, $product, $quantity, StockMovementReason::Issue, $this->now->subDays($firstDaysAgo - $i * $everyDays));
        }
    }

    public function test_a_negative_level_is_critical_and_comes_first(): void
    {
        $stock = $this->stock()->withLevel(1, 1, '40.000')->withLevel(1, 2, '-3.500');

        $analysis = $this->analyze($stock);

        $this->assertSame(FindingKind::NegativeStock, $analysis->findings[0]->kind);
        $this->assertSame(FindingSeverity::Critical, $analysis->findings[0]->severity);
        $this->assertSame(['quantity' => '-3.500'], $analysis->findings[0]->metrics);
        $this->assertSame(2, $analysis->findings[0]->productId);
    }

    public function test_a_product_that_runs_out_within_days_is_flagged_by_its_consumption(): void
    {
        $stock = $this->stock()->withLevel(1, 1, '5.000');
        $this->issues($stock, 1, 30, '-3.000', 30);

        $finding = $this->find($this->analyze($stock), FindingKind::SoonOutOfStock);

        $this->assertNotNull($finding);
        $this->assertSame(FindingSeverity::Critical, $finding->severity);
        $this->assertSame('3.000', $finding->metrics['average_daily_outflow']);
        $this->assertSame('1.6', $finding->metrics['days_of_cover']);
    }

    public function test_a_product_with_enough_cover_is_not_flagged(): void
    {
        $stock = $this->stock()->withLevel(1, 1, '500.000');
        $this->issues($stock, 1, 30, '-3.000', 30);

        $this->assertNull($this->find($this->analyze($stock), FindingKind::SoonOutOfStock));
    }

    public function test_only_consumption_counts_as_outflow(): void
    {
        $stock = $this->stock()->withLevel(1, 1, '5.000');
        $stock->withMovement(1, 1, '-4.000', StockMovementReason::TransferOut, $this->now->subDays(2));
        $stock->withMovement(1, 1, '-4.000', StockMovementReason::Adjustment, $this->now->subDays(1));

        $this->assertNull($this->find($this->analyze($stock), FindingKind::SoonOutOfStock));
    }

    public function test_a_consumption_that_doubled_recently_is_a_fast_depletion(): void
    {
        $stock = $this->stock()->withLevel(1, 1, '60.000');
        $this->issues($stock, 1, 23, '-1.000', 30);
        $this->issues($stock, 1, 7, '-3.000', 7);

        $finding = $this->find($this->analyze($stock), FindingKind::FastDepletion);

        $this->assertNotNull($finding);
        $this->assertSame('3.000', $finding->metrics['recent_daily_outflow']);
        $this->assertSame('1.000', $finding->metrics['earlier_daily_outflow']);
        $this->assertSame('20.0', $finding->metrics['days_of_cover']);
    }

    public function test_a_steady_consumption_is_not_a_fast_depletion(): void
    {
        $stock = $this->stock()->withLevel(1, 1, '60.000');
        $this->issues($stock, 1, 30, '-1.000', 30);

        $this->assertNull($this->find($this->analyze($stock), FindingKind::FastDepletion));
    }

    public function test_a_movement_far_above_the_typical_size_is_a_jump(): void
    {
        $stock = $this->stock()->withLevel(1, 1, '500.000');
        $this->issues($stock, 1, 6, '-1.000', 12, 2);
        $stock->withMovement(1, 1, '-250.000', StockMovementReason::Adjustment, $this->now->subDays(1));

        $finding = $this->find($this->analyze($stock), FindingKind::JumpingStock);

        $this->assertNotNull($finding);
        $this->assertSame('-250.000', $finding->metrics['movement_quantity']);
        $this->assertSame('1.000', $finding->metrics['typical_quantity']);
        $this->assertSame('adjustment', $finding->metrics['movement_reason']);
    }

    public function test_too_few_movements_never_make_a_jump(): void
    {
        $stock = $this->stock()->withLevel(1, 1, '500.000');
        $this->issues($stock, 1, 2, '-1.000', 5);
        $stock->withMovement(1, 1, '-250.000', StockMovementReason::Adjustment, $this->now->subDays(1));

        $this->assertNull($this->find($this->analyze($stock), FindingKind::JumpingStock));
    }

    public function test_stock_without_movements_for_the_dead_stock_period_is_dead_stock(): void
    {
        $stock = $this->stock()->withLevel(1, 1, '10.000')->withLevel(1, 2, '10.000')->withLevel(1, 3, '10.000');
        $stock->withMovement(1, 1, '5.000', StockMovementReason::Receipt, $this->now->subDays(100));
        $stock->withMovement(1, 2, '5.000', StockMovementReason::Receipt, $this->now->subDays(10));

        $analysis = $this->analyze($stock);

        $this->assertSame(100, $this->find($analysis, FindingKind::DeadStock, 1)?->metrics['days_since_last_movement']);
        $this->assertNull($this->find($analysis, FindingKind::DeadStock, 2));
        $this->assertArrayNotHasKey('days_since_last_movement', $this->find($analysis, FindingKind::DeadStock, 3)->metrics ?? ['days_since_last_movement' => 0]);
        $this->assertNotNull($this->find($analysis, FindingKind::DeadStock, 3));
    }

    public function test_a_level_that_went_negative_and_recovered_is_reported(): void
    {
        $stock = $this->stock()->withLevel(1, 1, '5.000');
        $stock->withMovement(1, 1, '-8.000', StockMovementReason::Issue, $this->now->subDays(9), true);
        $stock->withMovement(1, 1, '20.000', StockMovementReason::Receipt, $this->now->subDays(8));

        $finding = $this->find($this->analyze($stock), FindingKind::WentNegative);

        $this->assertNotNull($finding);
        $this->assertSame(FindingSeverity::Warning, $finding->severity);
    }

    public function test_a_low_stock_item_gets_a_reorder_suggestion_from_its_shortage_and_outflow(): void
    {
        $stock = $this->stock()->withLowStock(new LowStockItem(1, 7, '2.000', '10.000', '8.000', '1.500', 1.3));

        $finding = $this->find($this->analyze($stock), FindingKind::ReorderSuggestion, 7);

        $this->assertNotNull($finding);
        $this->assertSame('29.000', $finding->metrics['suggested_quantity']);
        $this->assertSame('1.3', $finding->metrics['days_of_cover']);
        $this->assertSame(FindingSeverity::Warning, $finding->severity);
    }

    public function test_an_empty_low_stock_item_is_critical_and_one_without_a_need_is_skipped(): void
    {
        $stock = $this->stock()
            ->withLowStock(new LowStockItem(1, 7, '0.000', '10.000', '10.000', null, null))
            ->withLowStock(new LowStockItem(1, 8, '10.000', '10.000', '0.000', null, null));

        $analysis = $this->analyze($stock);

        $this->assertSame(FindingSeverity::Critical, $this->find($analysis, FindingKind::ReorderSuggestion, 7)?->severity);
        $this->assertNull($this->find($analysis, FindingKind::ReorderSuggestion, 8));
    }

    public function test_only_active_locations_are_read(): void
    {
        $stock = $this->stock()->location(2, false)->withLevel(2, 1, '-9.000');

        $this->assertSame([], $this->analyze($stock)->findings);
    }

    public function test_the_analysis_is_bounded_and_takes_the_negative_levels_first(): void
    {
        $stock = $this->stock();

        foreach ([1 => '10.000', 2 => '20.000', 3 => '30.000', 4 => '40.000', 5 => '-1.000'] as $product => $quantity) {
            $stock->withLevel(1, $product, $quantity);
        }

        $analysis = $this->analyze($stock, new StockThresholds(maxPairs: 2));

        $this->assertSame(2, $analysis->analysedPairs);
        $this->assertTrue($analysis->truncated);
        $this->assertNotNull($this->find($analysis, FindingKind::NegativeStock, 5));
    }

    public function test_the_selection_keeps_only_the_extremes_across_locations(): void
    {
        $stock = $this->stock()->location(2);

        for ($product = 1; $product <= 10; $product++) {
            $stock->withLevel(1, $product, $product.'.000')->withLevel(2, $product + 10, ($product + 10).'.000');
        }

        $analysis = $this->analyze($stock, new StockThresholds(maxPairs: 4));
        $products = array_map(static fn (StockFinding $finding): int => $finding->productId, $analysis->findings);
        sort($products);

        $this->assertSame([1, 2, 19, 20], $products);
        $this->assertSame(4, $analysis->analysedPairs);
        $this->assertTrue($analysis->truncated);
    }

    public function test_the_findings_are_capped_and_sorted_by_severity(): void
    {
        $stock = $this->stock()->withLevel(1, 1, '10.000')->withLevel(1, 2, '-1.000')->withLevel(1, 3, '-2.000');

        $analysis = $this->analyze($stock, new StockThresholds(maxFindings: 2));

        $this->assertCount(2, $analysis->findings);
        $this->assertTrue($analysis->truncated);
        $this->assertSame([FindingSeverity::Critical, FindingSeverity::Critical], array_map(static fn (StockFinding $finding): FindingSeverity => $finding->severity, $analysis->findings));
    }

    public function test_a_partial_history_is_measured_over_the_days_it_covers(): void
    {
        $stock = $this->stock()->withLevel(1, 1, '10.000');
        $this->issues($stock, 1, 10, '-2.000', 4, 0);

        $finding = $this->find($this->analyze($stock, new StockThresholds(historyLimit: 10)), FindingKind::SoonOutOfStock);

        $this->assertNotNull($finding);
        $this->assertSame('5.000', $finding->metrics['average_daily_outflow']);
    }

    public function test_only_filters_the_findings_by_kind(): void
    {
        $stock = $this->stock()->withLevel(1, 1, '-1.000')->withLevel(1, 2, '10.000');

        $analysis = $this->analyze($stock);

        $this->assertCount(1, $analysis->only([FindingKind::NegativeStock])->findings);
        $this->assertSame($analysis->findings, $analysis->only([])->findings);
    }
}
