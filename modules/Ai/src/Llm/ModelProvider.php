<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Llm;

interface ModelProvider
{
    public function profile(): string;

    /**
     * @throws ModelProviderFailed
     */
    public function complete(ModelRequest $request): ModelResponse;
}
