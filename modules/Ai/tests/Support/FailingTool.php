<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Tests\Support;

use FountainTrade\Ai\Tools\DataCategory;
use FountainTrade\Ai\Tools\InvalidToolInput;
use FountainTrade\Ai\Tools\Tool;
use FountainTrade\Ai\Tools\ToolDefinition;
use FountainTrade\Ai\Tools\ToolOutput;
use FountainTrade\Ai\Tools\ToolRisk;
use RuntimeException;

final class FailingTool implements Tool
{
    public const string CANARY = 'canary-secret-4f9a';

    public static function definition(): ToolDefinition
    {
        return new ToolDefinition(
            name: 'failing_probe',
            description: 'Test tool that fails.',
            inputSchema: [
                'type' => 'object',
                'properties' => ['mode' => ['type' => 'string', 'maxLength' => 10, 'enum' => ['crash', 'reject']]],
                'required' => ['mode'],
                'additionalProperties' => false,
            ],
            permissions: ['catalog.products.view'],
            module: 'catalog',
            flag: 'ai.tools',
            risk: ToolRisk::Read,
            category: DataCategory::Catalog,
            outputFields: ['id'],
            maxRows: 1,
        );
    }

    public function execute(array $input): ToolOutput
    {
        if ($input['mode'] === 'reject') {
            throw InvalidToolInput::fields(['mode']);
        }

        throw new RuntimeException(self::CANARY);
    }
}
