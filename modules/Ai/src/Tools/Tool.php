<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Tools;

interface Tool
{
    public static function definition(): ToolDefinition;

    /**
     * @param  array<string, mixed>  $input
     *
     * @throws InvalidToolInput
     */
    public function execute(array $input): ToolOutput;
}
