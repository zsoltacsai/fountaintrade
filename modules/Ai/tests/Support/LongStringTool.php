<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Tests\Support;

use FountainTrade\Ai\Tools\DataCategory;
use FountainTrade\Ai\Tools\Tool;
use FountainTrade\Ai\Tools\ToolDefinition;
use FountainTrade\Ai\Tools\ToolOutput;
use FountainTrade\Ai\Tools\ToolRisk;

final class LongStringTool implements Tool
{
    public static function definition(): ToolDefinition
    {
        return new ToolDefinition(
            name: 'long_string_probe',
            description: 'Test tool that returns an oversized plain string.',
            inputSchema: ['type' => 'object', 'properties' => [], 'additionalProperties' => false],
            permissions: ['catalog.products.view'],
            module: 'catalog',
            flag: 'ai.tools',
            risk: ToolRisk::Read,
            category: DataCategory::Catalog,
            outputFields: ['code', 'note'],
            maxRows: 1,
            textFields: ['note' => 10],
        );
    }

    public function execute(array $input): ToolOutput
    {
        return ToolOutput::record(['code' => "ab\x07\x1B".str_repeat('x', 700), 'note' => 'short']);
    }
}
