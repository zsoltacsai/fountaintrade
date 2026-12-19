<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Tools\Builtin;

use FountainTrade\Ai\Tools\DataCategory;
use FountainTrade\Ai\Tools\Tool;
use FountainTrade\Ai\Tools\ToolDefinition;
use FountainTrade\Ai\Tools\ToolOutput;
use FountainTrade\Ai\Tools\ToolRisk;
use FountainTrade\Ai\Tools\ToolRunner;
use FountainTrade\Inventory\Contracts\StockLevelData;
use FountainTrade\Inventory\Contracts\StockLevelReader;

final readonly class GetStockLevels implements Tool
{
    private const int MAX_ROWS = 200;

    public function __construct(private StockLevelReader $levels) {}

    public static function definition(): ToolDefinition
    {
        return new ToolDefinition(
            name: 'get_stock_levels',
            description: 'Get the current stock quantity per location for up to 50 products of the current company (identifiers from search_products), optionally for one location.',
            inputSchema: [
                'type' => 'object',
                'properties' => [
                    'product_ids' => [
                        'type' => 'array',
                        'items' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 2147483647],
                        'minItems' => 1,
                        'maxItems' => 50,
                    ],
                    'location_id' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 2147483647],
                ],
                'required' => ['product_ids'],
                'additionalProperties' => false,
            ],
            permissions: ['inventory.stock.view'],
            module: 'inventory',
            flag: ToolRunner::FLAG,
            risk: ToolRisk::Read,
            category: DataCategory::Stock,
            outputFields: ['product_id', 'location_id', 'quantity', 'updated_at'],
            maxRows: self::MAX_ROWS,
        );
    }

    public function execute(array $input): ToolOutput
    {
        $productIds = array_values(array_unique(array_map(static fn (mixed $id): int => (int) $id, (array) $input['product_ids'])));
        $locations = is_int($input['location_id'] ?? null) ? [$input['location_id']] : null;

        $levels = $this->levels->levelsFor($productIds, $locations);

        return new ToolOutput(
            array_map(
                static fn (StockLevelData $level): array => [
                    'product_id' => $level->productId,
                    'location_id' => $level->locationId,
                    'quantity' => $level->quantity,
                    'updated_at' => $level->updatedAt?->toIso8601String(),
                ],
                array_slice($levels, 0, self::MAX_ROWS),
            ),
            truncated: count($levels) > self::MAX_ROWS,
        );
    }
}
