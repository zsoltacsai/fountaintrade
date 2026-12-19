<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Tests\Support;

use FountainTrade\Ai\Tools\DataCategory;
use FountainTrade\Ai\Tools\Tool;
use FountainTrade\Ai\Tools\ToolDefinition;
use FountainTrade\Ai\Tools\ToolOutput;
use FountainTrade\Ai\Tools\ToolRisk;

final class PersonalProbeTool implements Tool
{
    public static function definition(): ToolDefinition
    {
        return new ToolDefinition(
            name: 'personal_probe',
            description: 'Test tool of the read_personal class.',
            inputSchema: ['type' => 'object', 'properties' => [], 'additionalProperties' => false],
            permissions: ['catalog.products.view'],
            module: 'catalog',
            flag: 'ai.tools',
            risk: ToolRisk::ReadPersonal,
            category: DataCategory::Customers,
            outputFields: ['id'],
            maxRows: 1,
            personalSubject: 'probe_subject',
        );
    }

    public function execute(array $input): ToolOutput
    {
        return ToolOutput::record(['id' => 1]);
    }
}
