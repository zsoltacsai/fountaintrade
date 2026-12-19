<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Tools;

use FountainTrade\Ai\Models\ToolCall;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Support\Str;

final readonly class ToolCallRecorder
{
    public const string UNKNOWN_TOOL = '(unknown)';

    public function __construct(private ConfigRepository $config) {}

    /**
     * @param  array<array-key, mixed>  $input
     */
    public function record(Principal $principal, ?ToolDefinition $definition, array $input, ToolResult $result, int $durationMs): void
    {
        ToolCall::query()->create([
            'tenant_id' => $principal->tenantId,
            'user_id' => $principal->userId,
            'surface' => $principal->surface->value,
            'token_key_id' => $principal->tokenKeyId,
            'conversation_id' => $principal->conversationId,
            'tool' => $definition?->name ?? self::UNKNOWN_TOOL,
            'risk' => $definition?->risk->value,
            'arguments_hash' => $this->hash($input),
            'outcome' => $result->outcome->value,
            'reason' => $result->reason === null ? null : mb_substr($result->reason, 0, 40),
            'rows_returned' => $result->succeeded() ? count($result->rows) : 0,
            'duration_ms' => max(0, $durationMs),
            'request_id' => $principal->requestId ?? (string) Str::uuid(),
            'occurred_at' => now(),
        ]);
    }

    /**
     * @param  array<array-key, mixed>  $input
     */
    private function hash(array $input): string
    {
        $key = $this->config->get('app.key');

        return hash_hmac('sha256', $this->canonical($input), is_string($key) ? $key : '');
    }

    /**
     * @param  array<array-key, mixed>  $input
     */
    private function canonical(array $input): string
    {
        $normalise = static function (mixed $value) use (&$normalise): mixed {
            if (! is_array($value)) {
                return $value;
            }

            $value = array_map($normalise, $value);

            if (! array_is_list($value)) {
                ksort($value);
            }

            return $value;
        };

        return (string) json_encode($normalise($input), JSON_INVALID_UTF8_SUBSTITUTE | JSON_PRESERVE_ZERO_FRACTION);
    }
}
