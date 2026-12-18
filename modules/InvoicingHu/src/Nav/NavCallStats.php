<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Nav;

use Carbon\CarbonImmutable;
use FountainTrade\Invoicing\Contracts\Country\AuthorityOperationStat;
use Illuminate\Support\Facades\Cache;

final readonly class NavCallStats
{
    private const int BUCKET_TTL_SECONDS = 93600;

    public const int MAX_HOURS = 24;

    public function record(string $operation, bool $succeeded): void
    {
        $key = $this->key($operation, $succeeded ? 'ok' : 'failed', CarbonImmutable::now());
        Cache::add($key, 0, self::BUCKET_TTL_SECONDS);
        Cache::increment($key);
    }

    /**
     * @return list<AuthorityOperationStat>
     */
    public function operations(int $hours): array
    {
        $hours = max(1, min(self::MAX_HOURS, $hours));
        $now = CarbonImmutable::now();
        $stats = [];

        foreach (NavEndpoint::OPERATIONS as $operation) {
            $ok = $failed = 0;

            for ($offset = 0; $offset < $hours; $offset++) {
                $at = $now->subHours($offset);
                $ok += (int) Cache::get($this->key($operation, 'ok', $at), 0);
                $failed += (int) Cache::get($this->key($operation, 'failed', $at), 0);
            }

            if ($ok + $failed > 0) {
                $stats[] = new AuthorityOperationStat($operation, $ok + $failed, $failed);
            }
        }

        return $stats;
    }

    private function key(string $operation, string $outcome, CarbonImmutable $at): string
    {
        return 'invoicing-hu:nav:calls:'.$operation.':'.$outcome.':'.$at->utc()->format('YmdH');
    }
}
