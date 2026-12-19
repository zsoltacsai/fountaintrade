<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Llm;

final readonly class ModelUsage
{
    public function __construct(
        public int $inputTokens = 0,
        public int $outputTokens = 0,
    ) {}
}
