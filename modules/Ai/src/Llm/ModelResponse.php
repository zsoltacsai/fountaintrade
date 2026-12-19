<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Llm;

final readonly class ModelResponse
{
    /**
     * @param  list<ModelToolCall>  $toolCalls
     */
    public function __construct(
        public ?string $text,
        public array $toolCalls = [],
        public ModelFinish $finish = ModelFinish::Stop,
        public ModelUsage $usage = new ModelUsage,
        public string $model = '',
    ) {}
}
