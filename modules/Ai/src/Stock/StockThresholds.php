<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Stock;

use Illuminate\Contracts\Config\Repository;

final readonly class StockThresholds
{
    public function __construct(
        public int $windowDays = 30,
        public int $recentDays = 7,
        public int $deadStockDays = 90,
        public int $soonOutDays = 7,
        public int $criticalOutDays = 3,
        public int $reorderDays = 14,
        public string $depletionFactor = '2',
        public string $jumpFactor = '10',
        public int $jumpMinMovements = 5,
        public int $historyLimit = 50,
        public int $maxPairs = 100,
        public int $maxFindings = 200,
    ) {}

    public static function fromConfig(Repository $config): self
    {
        $default = new self;

        return new self(
            windowDays: self::int($config, 'window_days', $default->windowDays, 7, 90),
            recentDays: self::int($config, 'recent_days', $default->recentDays, 1, 30),
            deadStockDays: self::int($config, 'dead_stock_days', $default->deadStockDays, 14, 730),
            soonOutDays: self::int($config, 'soon_out_days', $default->soonOutDays, 1, 60),
            criticalOutDays: self::int($config, 'critical_out_days', $default->criticalOutDays, 1, 30),
            reorderDays: self::int($config, 'reorder_days', $default->reorderDays, 1, 120),
            depletionFactor: self::number($config, 'depletion_factor', $default->depletionFactor),
            jumpFactor: self::number($config, 'jump_factor', $default->jumpFactor),
            jumpMinMovements: self::int($config, 'jump_min_movements', $default->jumpMinMovements, 3, 50),
            historyLimit: self::int($config, 'history_limit', $default->historyLimit, 10, 200),
            maxPairs: self::int($config, 'max_pairs', $default->maxPairs, 1, 500),
            maxFindings: self::int($config, 'max_findings', $default->maxFindings, 1, 1000),
        );
    }

    private static function int(Repository $config, string $key, int $default, int $min, int $max): int
    {
        $value = $config->get('ai.stock.'.$key, $default);

        return is_int($value) ? max($min, min($max, $value)) : $default;
    }

    private static function number(Repository $config, string $key, string $default): string
    {
        $value = $config->get('ai.stock.'.$key, $default);
        $text = is_int($value) || is_string($value) ? (string) $value : $default;

        return preg_match('/^\d{1,3}(\.\d{1,2})?$/', $text) === 1 && Decimal::compare($text, '1', 2) >= 0 ? $text : $default;
    }
}
