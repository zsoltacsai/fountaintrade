<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Llm;

final readonly class ModelToolCall
{
    /**
     * @param  array<array-key, mixed>  $arguments
     */
    public function __construct(
        public string $id,
        public string $name,
        public array $arguments,
    ) {}
}
