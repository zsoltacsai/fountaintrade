<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Tools;

final class ToolRegistry
{
    /** @var array<string, class-string<Tool>> */
    private array $tools = [];

    /** @var array<string, ToolDefinition> */
    private array $definitions = [];

    /**
     * @param  class-string  $tool
     *
     * @throws InvalidToolDefinition
     */
    public function register(string $tool): void
    {
        if (! is_subclass_of($tool, Tool::class)) {
            throw InvalidToolDefinition::because('A tool must implement the Tool interface.');
        }

        $definition = $tool::definition();

        if (isset($this->tools[$definition->name])) {
            throw InvalidToolDefinition::because('The tool name is already registered.');
        }

        $this->tools[$definition->name] = $tool;
        $this->definitions[$definition->name] = $definition;
    }

    public function has(string $name): bool
    {
        return isset($this->tools[$name]);
    }

    /**
     * @return class-string<Tool>|null
     */
    public function classOf(string $name): ?string
    {
        return $this->tools[$name] ?? null;
    }

    public function definition(string $name): ?ToolDefinition
    {
        return $this->definitions[$name] ?? null;
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        $names = array_keys($this->tools);
        sort($names);

        return $names;
    }

    /**
     * @return list<ToolDefinition>
     */
    public function definitions(): array
    {
        return array_map(fn (string $name): ToolDefinition => $this->definitions[$name], $this->names());
    }
}
