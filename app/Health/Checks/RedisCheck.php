<?php

declare(strict_types=1);

namespace App\Health\Checks;

use App\Health\HealthCheck;
use Illuminate\Redis\RedisManager;

final readonly class RedisCheck implements HealthCheck
{
    public function __construct(private RedisManager $redis) {}

    public function name(): string
    {
        return 'redis';
    }

    public function check(): bool
    {
        $reply = $this->redis->connection()->command('ping');

        return $reply === true || (is_string($reply) && str_contains(strtoupper($reply), 'PONG'));
    }
}
