<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Tools\Builtin;

use FountainTrade\Ai\Tools\DataCategory;
use FountainTrade\Ai\Tools\Tool;
use FountainTrade\Ai\Tools\ToolDefinition;
use FountainTrade\Ai\Tools\ToolOutput;
use FountainTrade\Ai\Tools\ToolRisk;
use FountainTrade\Ai\Tools\ToolRunner;
use FountainTrade\Inventory\Contracts\LowStockItem;
use FountainTrade\Inventory\Contracts\LowStockMonitor;

final readonly class ListLowStock implements Tool
{
    private const int DEFAULT_LIMIT = 20;

    public function __construct(private LowStockMonitor $monitor) {}

    public static function definition(): ToolDefinition
    {
        return new ToolDefinition(
            name: 'list_low_stock',
            description: 'List the most urgent products that are below their minimum stock (lowest cover first) and the total number of low stock products.',
            inputSchema: [
                'type' => 'object',
                'properties' => [
                    'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50],
                ],
                'additionalProperties' => false,
            ],
            permissions: ['inventory.stock.view'],
            module: 'inventory',
            flag: ToolRunner::FLAG,
            risk: ToolRisk::Read,
            category: DataCategory::Stock,
            outputFields: ['product_id', 'location_id', 'quantity', 'min_quantity', 'shortage', 'average_daily_outflow', 'days_of_cover', 'total_low_stock'],
            maxRows: 50,
        );
    }

    public function execute(array $input): ToolOutput
    {
        $limit = is_int($input['limit'] ?? null) ? $input['limit'] : self::DEFAULT_LIMIT;
        $summary = $this->monitor->mostUrgent($limit);

        return new ToolOutput(
            array_map(static fn (LowStockItem $item): array => [
                'product_id' => $item->productId,
                'location_id' => $item->locationId,
                'quantity' => $item->quantity,
                'min_quantity' => $item->minQuantity,
                'shortage' => $item->shortage,
                'average_daily_outflow' => $item->averageDailyOutflow,
                'days_of_cover' => $item->daysOfCover === null ? null : number_format($item->daysOfCover, 1, '.', ''),
            ], $summary->items),
            ['total_low_stock' => $summary->total],
            $summary->total > count($summary->items),
        );
    }
}
