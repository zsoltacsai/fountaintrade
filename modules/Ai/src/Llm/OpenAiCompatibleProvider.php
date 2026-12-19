<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Llm;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Throwable;

final readonly class OpenAiCompatibleProvider implements ModelProvider
{
    public const string DRIVER = 'openai_compatible';

    private const int MAX_BODY_BYTES = 4_194_304;

    private const int MAX_TEXT_CHARACTERS = 32_000;

    private const int MAX_TOOL_CALLS = 16;

    private const int MAX_ARGUMENT_BYTES = 65_536;

    private const int MAX_RETRY_AFTER_SECONDS = 3600;

    private string $endpoint;

    private string $model;

    private ?string $apiKey;

    private int $timeout;

    private int $connectTimeout;

    private int $retries;

    private int $retryDelayMilliseconds;

    private bool $jsonMode;

    /**
     * @throws ModelProviderUnavailable
     */
    public function __construct(private Factory $http, private ProviderProfile $profile)
    {
        $baseUrl = $profile->string('base_url');
        $model = $profile->string('model');

        if ($baseUrl === null || $model === null) {
            throw new ModelProviderUnavailable(ModelProviderUnavailable::NOT_CONFIGURED);
        }

        $parts = parse_url($baseUrl);

        if (! is_array($parts) || ! in_array($parts['scheme'] ?? null, ['http', 'https'], true) || ! isset($parts['host']) || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            throw new ModelProviderUnavailable(ModelProviderUnavailable::NOT_CONFIGURED);
        }

        $this->endpoint = rtrim($baseUrl, '/').'/chat/completions';
        $this->model = $model;
        $this->apiKey = $profile->string('api_key');
        $this->timeout = $profile->integer('timeout', 30, 1, 300);
        $this->connectTimeout = $profile->integer('connect_timeout', 5, 1, 60);
        $this->retries = $profile->integer('retries', 1, 0, 3);
        $this->retryDelayMilliseconds = $profile->integer('retry_delay_ms', 250, 0, 5000);
        $this->jsonMode = $profile->flag('json_mode');
    }

    public function profile(): string
    {
        return $this->profile->name;
    }

    public function complete(ModelRequest $request): ModelResponse
    {
        $body = (string) json_encode($this->payload($request), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        $attempt = 0;

        while (true) {
            try {
                return $this->read($this->send($body));
            } catch (ModelProviderFailed $failure) {
                $retryable = in_array($failure->kind, [ModelFailureKind::Timeout, ModelFailureKind::Network, ModelFailureKind::Server], true);

                if (! $retryable || $attempt >= $this->retries) {
                    throw $failure;
                }

                $attempt++;

                if ($this->retryDelayMilliseconds > 0) {
                    usleep($this->retryDelayMilliseconds * 1000 * $attempt);
                }
            }
        }
    }

    /**
     * @throws ModelProviderFailed
     */
    private function send(string $body): Response
    {
        try {
            return $this->pending()->withBody($body, 'application/json')->post($this->endpoint);
        } catch (ConnectionException $exception) {
            throw new ModelProviderFailed(str_contains(strtolower($exception->getMessage()), 'timed out') ? ModelFailureKind::Timeout : ModelFailureKind::Network);
        } catch (Throwable) {
            throw new ModelProviderFailed(ModelFailureKind::Network);
        }
    }

    private function pending(): PendingRequest
    {
        $pending = $this->http
            ->withOptions(['allow_redirects' => false, 'verify' => true, 'connect_timeout' => $this->connectTimeout, 'timeout' => $this->timeout])
            ->acceptJson();

        return $this->apiKey === null ? $pending : $pending->withToken($this->apiKey);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(ModelRequest $request): array
    {
        $messages = [['role' => 'system', 'content' => $request->system]];

        foreach ($request->messages as $message) {
            $entry = ['role' => $message->role->value, 'content' => $message->content];

            if ($message->toolCallId !== null) {
                $entry['tool_call_id'] = $message->toolCallId;
            }

            if ($message->toolCalls !== []) {
                $entry['tool_calls'] = array_map(static fn (ModelToolCall $call): array => [
                    'id' => $call->id,
                    'type' => 'function',
                    'function' => ['name' => $call->name, 'arguments' => (string) json_encode($call->arguments === [] ? (object) [] : $call->arguments, JSON_UNESCAPED_UNICODE)],
                ], $message->toolCalls);
            }

            $messages[] = $entry;
        }

        $payload = [
            'model' => $this->model,
            'messages' => $messages,
            'max_tokens' => $request->maxOutputTokens,
            'temperature' => $request->temperature,
        ];

        if ($request->tools !== []) {
            $payload['tools'] = array_map(static fn (ModelTool $tool): array => [
                'type' => 'function',
                'function' => ['name' => $tool->name, 'description' => $tool->description, 'parameters' => $tool->inputSchema],
            ], $request->tools);
        }

        if ($request->expectJson && $this->jsonMode) {
            $payload['response_format'] = ['type' => 'json_object'];
        }

        return $payload;
    }

    /**
     * @throws ModelProviderFailed
     */
    private function read(Response $response): ModelResponse
    {
        $status = $response->status();

        if ($status === 401 || $status === 403) {
            throw new ModelProviderFailed(ModelFailureKind::Unauthorized);
        }

        if ($status === 429) {
            throw new ModelProviderFailed(ModelFailureKind::RateLimited, $this->retryAfter($response));
        }

        if ($status >= 500) {
            throw new ModelProviderFailed(ModelFailureKind::Server);
        }

        if ($status >= 400) {
            throw new ModelProviderFailed(ModelFailureKind::BadRequest);
        }

        if ($status < 200 || $status >= 300 || strlen($response->body()) > self::MAX_BODY_BYTES) {
            throw new ModelProviderFailed(ModelFailureKind::InvalidResponse);
        }

        $decoded = json_decode($response->body(), true);
        $choices = is_array($decoded) ? ($decoded['choices'] ?? null) : null;
        $choice = is_array($choices) && isset($choices[0]) && is_array($choices[0]) ? $choices[0] : null;
        $message = $choice !== null && is_array($choice['message'] ?? null) ? $choice['message'] : null;

        if (! is_array($decoded) || $choice === null || $message === null) {
            throw new ModelProviderFailed(ModelFailureKind::InvalidResponse);
        }

        $content = $message['content'] ?? null;

        if ($content !== null && ! is_string($content)) {
            throw new ModelProviderFailed(ModelFailureKind::InvalidResponse);
        }

        $usage = is_array($decoded['usage'] ?? null) ? $decoded['usage'] : [];
        $model = $decoded['model'] ?? null;

        return new ModelResponse(
            text: $content === null ? null : mb_substr($content, 0, self::MAX_TEXT_CHARACTERS),
            toolCalls: $this->toolCalls($message['tool_calls'] ?? null),
            finish: match ($choice['finish_reason'] ?? null) {
                'stop' => ModelFinish::Stop,
                'tool_calls' => ModelFinish::ToolCalls,
                'length' => ModelFinish::Length,
                default => ModelFinish::Other,
            },
            usage: new ModelUsage(
                is_int($usage['prompt_tokens'] ?? null) ? max(0, $usage['prompt_tokens']) : 0,
                is_int($usage['completion_tokens'] ?? null) ? max(0, $usage['completion_tokens']) : 0,
            ),
            model: is_string($model) ? mb_substr($model, 0, 100) : $this->model,
        );
    }

    /**
     * @return list<ModelToolCall>
     *
     * @throws ModelProviderFailed
     */
    private function toolCalls(mixed $raw): array
    {
        if ($raw === null) {
            return [];
        }

        if (! is_array($raw) || count($raw) > self::MAX_TOOL_CALLS) {
            throw new ModelProviderFailed(ModelFailureKind::InvalidResponse);
        }

        $calls = [];

        foreach ($raw as $call) {
            $function = is_array($call) && is_array($call['function'] ?? null) ? $call['function'] : null;
            $id = is_array($call) ? ($call['id'] ?? null) : null;
            $name = $function['name'] ?? null;
            $arguments = $function['arguments'] ?? '{}';

            if (is_string($arguments) && strlen($arguments) > self::MAX_ARGUMENT_BYTES) {
                throw new ModelProviderFailed(ModelFailureKind::InvalidResponse);
            }

            $decoded = is_string($arguments) ? json_decode($arguments === '' ? '{}' : $arguments, true) : null;

            if (! is_string($id) || ! is_string($name) || ! is_array($decoded)) {
                throw new ModelProviderFailed(ModelFailureKind::InvalidResponse);
            }

            $calls[] = new ModelToolCall($id, $name, $decoded);
        }

        return $calls;
    }

    private function retryAfter(Response $response): ?int
    {
        $value = trim($response->header('Retry-After'));

        return $value !== '' && ctype_digit($value) ? min((int) $value, self::MAX_RETRY_AFTER_SECONDS) : null;
    }
}
