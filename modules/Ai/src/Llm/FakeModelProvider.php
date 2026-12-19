<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Llm;

final class FakeModelProvider implements ModelProvider
{
    /**
     * @var list<ModelRequest>
     */
    public array $requests = [];

    /**
     * @param  list<ModelResponse|ModelProviderFailed>  $script
     */
    public function __construct(private readonly string $profile = 'fake', private array $script = []) {}

    public function profile(): string
    {
        return $this->profile;
    }

    public function complete(ModelRequest $request): ModelResponse
    {
        $this->requests[] = $request;

        $next = array_shift($this->script);

        if ($next instanceof ModelProviderFailed) {
            throw $next;
        }

        return $next ?? new ModelResponse(
            text: 'Fake model response.',
            finish: ModelFinish::Stop,
            usage: new ModelUsage(max(1, intdiv(strlen($request->system), 4)), 4),
            model: 'fake',
        );
    }
}
