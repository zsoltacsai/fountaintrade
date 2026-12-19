<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Llm;

final readonly class ModelMessage
{
    /**
     * @param  list<ModelToolCall>  $toolCalls
     */
    public function __construct(
        public ModelRole $role,
        public string $content,
        public ?string $toolCallId = null,
        public array $toolCalls = [],
    ) {}
}
