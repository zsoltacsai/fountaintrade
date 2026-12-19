<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Tests\Support;

use FountainTrade\Ai\Tools\DataCategory;
use FountainTrade\Ai\Tools\Tool;
use FountainTrade\Ai\Tools\ToolDefinition;
use FountainTrade\Ai\Tools\ToolOutput;
use FountainTrade\Ai\Tools\ToolRisk;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;

final readonly class TenantProbeTool implements Tool
{
    public function __construct(private TenantContext $tenants) {}

    public static function definition(): ToolDefinition
    {
        return new ToolDefinition(
            name: 'tenant_probe',
            description: 'Test tool that reports the tenant it runs in.',
            inputSchema: ['type' => 'object', 'properties' => [], 'additionalProperties' => false],
            permissions: ['catalog.products.view'],
            module: 'catalog',
            flag: 'ai.tools',
            risk: ToolRisk::Read,
            category: DataCategory::Catalog,
            outputFields: ['tenant_id'],
            maxRows: 1,
        );
    }

    public function execute(array $input): ToolOutput
    {
        return ToolOutput::record(['tenant_id' => (int) $this->tenants->currentTenantId()]);
    }
}
