<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Llm;

use InvalidArgumentException;

final readonly class ModelRequest
{
    public const int MAX_OUTPUT_TOKENS = 8192;

    /**
     * @param  list<ModelMessage>  $messages
     * @param  list<ModelTool>  $tools
     */
    public function __construct(
        public string $system,
        public array $messages,
        public array $tools = [],
        public int $maxOutputTokens = 1024,
        public float $temperature = 0.0,
        public bool $expectJson = false,
    ) {
        if ($messages === []) {
            throw new InvalidArgumentException('A model request needs at least one message.');
        }

        if ($maxOutputTokens < 1 || $maxOutputTokens > self::MAX_OUTPUT_TOKENS) {
            throw new InvalidArgumentException('The output token limit is out of range.');
        }

        if ($temperature < 0.0 || $temperature > 2.0) {
            throw new InvalidArgumentException('The temperature is out of range.');
        }
    }
}
