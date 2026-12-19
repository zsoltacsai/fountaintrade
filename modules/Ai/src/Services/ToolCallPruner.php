<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Services;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Database\ConnectionInterface;

final readonly class ToolCallPruner
{
    public const int DEFAULT_DAYS = 180;

    private const int CHUNK = 1000;

    public function __construct(
        private ConnectionInterface $database,
        private ConfigRepository $config,
    ) {}

    public function configuredDays(): int
    {
        $days = $this->config->get('ai.calls.retention_days', self::DEFAULT_DAYS);

        return is_int($days) ? $days : self::DEFAULT_DAYS;
    }

    public function prune(int $days, bool $dryRun = false): int
    {
        $cutoff = CarbonImmutable::now()->subDays($days)->format('Y-m-d H:i:s');
        $query = fn () => $this->database->table('ai_tool_calls')->where('occurred_at', '<', $cutoff);

        if ($dryRun) {
            return $query()->count();
        }

        $deleted = 0;

        do {
            $ids = $query()->orderBy('id')->limit(self::CHUNK)->pluck('id')->all();

            if ($ids !== []) {
                $deleted += $this->database->table('ai_tool_calls')->whereIn('id', $ids)->delete();
            }
        } while (count($ids) === self::CHUNK);

        return $deleted;
    }
}
