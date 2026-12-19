<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Llm;

final readonly class ModelTool
{
    /**
     * @param  array<string, mixed>  $inputSchema
     */
    public function __construct(
        public string $name,
        public string $description,
        public array $inputSchema,
    ) {}
}
