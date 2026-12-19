<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Tests\Support;

use FountainTrade\Ai\Tools\DataCategory;
use FountainTrade\Ai\Tools\Tool;
use FountainTrade\Ai\Tools\ToolDefinition;
use FountainTrade\Ai\Tools\ToolOutput;
use FountainTrade\Ai\Tools\ToolRisk;

final class EchoTool implements Tool
{
    public static int $executions = 0;

    public static function definition(): ToolDefinition
    {
        return new ToolDefinition(
            name: 'echo_rows',
            description: 'Test tool that returns more than it may.',
            inputSchema: [
                'type' => 'object',
                'properties' => [
                    'count' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 10],
                    'label' => ['type' => 'string', 'maxLength' => 20],
                ],
                'required' => ['count'],
                'additionalProperties' => false,
            ],
            permissions: ['catalog.products.view'],
            module: 'catalog',
            flag: 'ai.tools',
            risk: ToolRisk::Read,
            category: DataCategory::Catalog,
            outputFields: ['id', 'text', 'blob'],
            maxRows: 3,
            textFields: ['text' => 5],
        );
    }

    public function execute(array $input): ToolOutput
    {
        self::$executions++;

        $rows = [];

        for ($index = 1; $index <= $input['count']; $index++) {
            $rows[] = ['id' => $index, 'text' => "abc\x07defghij", 'blob' => ['nested' => true], 'secret' => 'leaked'];
        }

        return new ToolOutput($rows, ['id' => 99, 'secret' => 'leaked']);
    }
}
