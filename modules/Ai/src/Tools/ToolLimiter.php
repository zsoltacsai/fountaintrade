<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Tools;

use Illuminate\Cache\RateLimiter;
use Illuminate\Contracts\Config\Repository as ConfigRepository;

final readonly class ToolLimiter
{
    private const int WINDOW_SECONDS = 60;

    public function __construct(
        private RateLimiter $limiter,
        private ConfigRepository $config,
    ) {}

    public function retryAfter(Principal $principal): ?int
    {
        $buckets = [
            ['tenant:'.$principal->tenantId, $this->limit('tenant_per_minute', 120)],
            ['user:'.$principal->tenantId.':'.$principal->userId, $this->limit('user_per_minute', 60)],
        ];

        if ($principal->tokenKeyId !== null) {
            $buckets[] = ['key:'.$principal->tokenKeyId, $this->limit('key_per_minute', 60)];
        }

        $retryAfter = null;

        foreach ($buckets as [$name, $maximum]) {
            $key = 'ai:tools:'.$name;

            if ($this->limiter->hit($key, self::WINDOW_SECONDS) > $maximum) {
                $retryAfter = max($retryAfter ?? 1, $this->limiter->availableIn($key));
            }
        }

        return $retryAfter;
    }

    private function limit(string $name, int $default): int
    {
        $value = $this->config->get('ai.limits.'.$name);

        return is_int($value) && $value >= 1 ? $value : $default;
    }
}
