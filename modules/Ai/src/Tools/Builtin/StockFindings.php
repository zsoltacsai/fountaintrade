<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Tools\Builtin;

use FountainTrade\Ai\Stock\FindingKind;
use FountainTrade\Ai\Stock\StockAnalyzer;
use FountainTrade\Ai\Stock\StockFinding;
use FountainTrade\Ai\Tools\DataCategory;
use FountainTrade\Ai\Tools\Tool;
use FountainTrade\Ai\Tools\ToolDefinition;
use FountainTrade\Ai\Tools\ToolOutput;
use FountainTrade\Ai\Tools\ToolRisk;
use FountainTrade\Ai\Tools\ToolRunner;

final readonly class StockFindings implements Tool
{
    private const int DEFAULT_LIMIT = 20;

    private const int MAX_ROWS = 50;

    private const array METRICS = [
        'quantity',
        'min_quantity',
        'shortage',
        'suggested_quantity',
        'days_of_cover',
        'average_daily_outflow',
        'recent_daily_outflow',
        'earlier_daily_outflow',
        'movement_id',
        'movement_reason',
        'movement_quantity',
        'typical_quantity',
        'days_since_last_movement',
    ];

    public function __construct(private StockAnalyzer $analyzer) {}

    public static function definition(): ToolDefinition
    {
        return new ToolDefinition(
            name: 'stock_findings',
            description: 'List the stock anomalies and suggestions found by the deterministic stock rules (negative stock, stock that went negative, jumping stock, soon out of stock, fast depletion, reorder suggestion, dead stock), most severe first, optionally for some kinds only.',
            inputSchema: [
                'type' => 'object',
                'properties' => [
                    'kinds' => [
                        'type' => 'array',
                        'items' => ['type' => 'string', 'maxLength' => 32, 'enum' => FindingKind::values()],
                        'maxItems' => 7,
                    ],
                    'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => self::MAX_ROWS],
                ],
                'additionalProperties' => false,
            ],
            permissions: ['inventory.stock.view'],
            module: 'inventory',
            flag: ToolRunner::FLAG,
            risk: ToolRisk::Read,
            category: DataCategory::Stock,
            outputFields: ['kind', 'severity', 'location_id', 'product_id', ...self::METRICS, 'analysed_pairs', 'total_findings'],
            maxRows: self::MAX_ROWS,
        );
    }

    public function execute(array $input): ToolOutput
    {
        $kinds = [];

        foreach ((array) ($input['kinds'] ?? []) as $kind) {
            $parsed = is_string($kind) ? FindingKind::tryFrom($kind) : null;

            if ($parsed instanceof FindingKind) {
                $kinds[] = $parsed;
            }
        }

        $limit = is_int($input['limit'] ?? null) ? $input['limit'] : self::DEFAULT_LIMIT;
        $analysis = $this->analyzer->analyze()->only($kinds);
        $shown = array_slice($analysis->findings, 0, $limit);

        return new ToolOutput(
            array_map(static fn (StockFinding $finding): array => [
                'kind' => $finding->kind->value,
                'severity' => $finding->severity->value,
                'location_id' => $finding->locationId,
                'product_id' => $finding->productId,
                ...array_intersect_key($finding->metrics, array_flip(self::METRICS)),
            ], $shown),
            ['analysed_pairs' => $analysis->analysedPairs, 'total_findings' => count($analysis->findings)],
            $analysis->truncated || count($analysis->findings) > count($shown),
        );
    }
}
