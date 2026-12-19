<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Tests\Tools;

use FountainTrade\Ai\Tools\DataCategory;
use FountainTrade\Ai\Tools\InvalidToolDefinition;
use FountainTrade\Ai\Tools\ToolDefinition;
use FountainTrade\Ai\Tools\ToolRisk;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ToolDefinitionTest extends TestCase
{
    /**
     * @param  array<string, mixed>  $overrides
     */
    private function definition(array $overrides = []): ToolDefinition
    {
        return new ToolDefinition(...[
            'name' => 'probe_tool',
            'description' => 'A probe.',
            'inputSchema' => ['type' => 'object', 'properties' => [], 'additionalProperties' => false],
            'permissions' => ['catalog.products.view'],
            'module' => 'catalog',
            'flag' => 'ai.tools',
            'risk' => ToolRisk::Read,
            'category' => DataCategory::Catalog,
            'outputFields' => ['id', 'name'],
            'maxRows' => 10,
            'textFields' => ['name' => 50],
            ...$overrides,
        ]);
    }

    public function test_a_well_formed_definition_is_accepted(): void
    {
        $this->assertSame('probe_tool', $this->definition()->name);
    }

    public function test_a_read_personal_tool_names_the_subject_of_its_personal_data(): void
    {
        $definition = $this->definition(['risk' => ToolRisk::ReadPersonal, 'personalSubject' => 'customers_customer']);

        $this->assertSame('customers_customer', $definition->personalSubject);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function invalid(): iterable
    {
        yield 'camel case name' => [['name' => 'probeTool']];
        yield 'short name' => [['name' => 'ab']];
        yield 'empty description' => [['description' => '  ']];
        yield 'no permission' => [['permissions' => []]];
        yield 'duplicate permission' => [['permissions' => ['a.b', 'a.b']]];
        yield 'no row cap' => [['maxRows' => 0]];
        yield 'row cap above the ceiling' => [['maxRows' => ToolDefinition::MAX_ROWS_CAP + 1]];
        yield 'no output fields' => [['outputFields' => [], 'textFields' => []]];
        yield 'duplicate output field' => [['outputFields' => ['id', 'id'], 'textFields' => []]];
        yield 'text field outside the allowlist' => [['textFields' => ['title' => 50]]];
        yield 'text field without a cap' => [['textFields' => ['name' => 0]]];
        yield 'read_personal without a subject' => [['risk' => ToolRisk::ReadPersonal]];
        yield 'subject on a read tool' => [['personalSubject' => 'customers_customer']];
        yield 'malformed subject' => [['risk' => ToolRisk::ReadPersonal, 'personalSubject' => 'Customers Customer']];
        yield 'open input schema' => [['inputSchema' => ['type' => 'object', 'properties' => []]]];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('invalid')]
    public function test_an_invalid_definition_is_rejected(array $overrides): void
    {
        $this->expectException(InvalidToolDefinition::class);

        $this->definition($overrides);
    }
}
