<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Tests\Tools;

use FountainTrade\Ai\Tests\Support\EchoTool;
use FountainTrade\Ai\Tests\Support\FailingTool;
use FountainTrade\Ai\Tools\BuiltInTools;
use FountainTrade\Ai\Tools\InvalidToolDefinition;
use FountainTrade\Ai\Tools\ToolDefinition;
use FountainTrade\Ai\Tools\ToolRegistry;
use PHPUnit\Framework\TestCase;
use stdClass;

final class ToolRegistryTest extends TestCase
{
    public function test_it_lists_registered_tools_by_name(): void
    {
        $registry = new ToolRegistry;
        $registry->register(FailingTool::class);
        $registry->register(EchoTool::class);

        $this->assertSame(['echo_rows', 'failing_probe'], $registry->names());
        $this->assertSame(EchoTool::class, $registry->classOf('echo_rows'));
        $this->assertSame('failing_probe', $registry->definition('failing_probe')?->name);
        $this->assertTrue($registry->has('echo_rows'));
        $this->assertFalse($registry->has('delete_everything'));
        $this->assertNull($registry->classOf('delete_everything'));
        $this->assertNull($registry->definition('delete_everything'));
        $this->assertSame(['echo_rows', 'failing_probe'], array_map(static fn (ToolDefinition $definition): string => $definition->name, $registry->definitions()));
    }

    public function test_a_name_cannot_be_registered_twice(): void
    {
        $registry = new ToolRegistry;
        $registry->register(EchoTool::class);

        $this->expectException(InvalidToolDefinition::class);

        $registry->register(EchoTool::class);
    }

    public function test_only_tools_can_be_registered(): void
    {
        $this->expectException(InvalidToolDefinition::class);

        (new ToolRegistry)->register(stdClass::class);
    }

    public function test_the_built_in_tools_are_unique(): void
    {
        $registry = new ToolRegistry;

        foreach (BuiltInTools::all() as $tool) {
            $registry->register($tool);
        }

        $this->assertCount(count(BuiltInTools::all()), $registry->names());
    }
}
