<?php

declare(strict_types=1);

namespace App\Monitoring;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Repository;
use Throwable;

final readonly class ExceptionCounter
{
    private const int RETENTION_SECONDS = 7200;

    public function __construct(private Repository $cache) {}

    public function record(Throwable $exception): void
    {
        try {
            $key = $this->key(CarbonImmutable::now());

            if (! $this->cache->add($key, 1, self::RETENTION_SECONDS)) {
                $this->cache->increment($key);
            }
        } catch (Throwable) {
        }
    }

    public function lastMinutes(int $minutes): int
    {
        $total = 0;
        $now = CarbonImmutable::now();

        try {
            for ($offset = 0; $offset < max(1, $minutes); $offset++) {
                $total += (int) $this->cache->get($this->key($now->subMinutes($offset)), 0);
            }
        } catch (Throwable) {
            return 0;
        }

        return $total;
    }

    private function key(CarbonImmutable $moment): string
    {
        return 'monitoring.exceptions.'.$moment->format('YmdHi');
    }
}
