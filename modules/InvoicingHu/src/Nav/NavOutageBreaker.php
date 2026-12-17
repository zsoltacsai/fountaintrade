<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Nav;

use FountainTrade\Invoicing\Contracts\NavEnvironment;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

final readonly class NavOutageBreaker
{
    public const string MAINTENANCE_MODE = 'MAINTENANCE_MODE';

    private const int OPEN_TTL_SECONDS = 86400;

    public function allows(NavEnvironment $environment): bool
    {
        if (! $this->isOpen($environment)) {
            return true;
        }

        return Cache::add($this->key($environment, 'probe'), 1, $this->setting('probe_seconds', 30));
    }

    public function isOpen(NavEnvironment $environment): bool
    {
        return Cache::has($this->key($environment, 'open'));
    }

    public function record(NavEnvironment $environment, NavCallResult $call): void
    {
        if ($this->indicatesOutage($call)) {
            $this->failure($environment, $call);

            return;
        }

        if ($call->httpStatus !== null) {
            $this->recovered($environment);
        }
    }

    private function indicatesOutage(NavCallResult $call): bool
    {
        return $call->noResponse
            || $call->errorCode === self::MAINTENANCE_MODE
            || ($call->httpStatus !== null && $call->httpStatus >= 500);
    }

    private function failure(NavEnvironment $environment, NavCallResult $call): void
    {
        if ($this->isOpen($environment)) {
            return;
        }

        $counter = $this->key($environment, 'failures');
        Cache::add($counter, 0, $this->setting('window_seconds', 60));
        $failures = (int) Cache::increment($counter);

        if ($call->errorCode !== self::MAINTENANCE_MODE && $failures < $this->setting('threshold', 3)) {
            return;
        }

        if (Cache::add($this->key($environment, 'open'), now()->getTimestamp(), self::OPEN_TTL_SECONDS)) {
            Cache::put($this->key($environment, 'probe'), 1, $this->setting('probe_seconds', 30));
            Log::error('invoicing_hu.nav.outage_started', ['environment' => $environment->value, 'code' => $call->errorCode]);
        }
    }

    private function recovered(NavEnvironment $environment): void
    {
        Cache::forget($this->key($environment, 'failures'));
        $openedAt = Cache::pull($this->key($environment, 'open'));

        if ($openedAt === null) {
            return;
        }

        Cache::forget($this->key($environment, 'probe'));
        Log::notice('invoicing_hu.nav.outage_ended', [
            'environment' => $environment->value,
            'started_at' => is_int($openedAt) ? $openedAt : null,
            'duration_seconds' => is_int($openedAt) ? max(0, now()->getTimestamp() - $openedAt) : null,
        ]);
    }

    private function setting(string $name, int $default): int
    {
        $value = config('invoicing-hu.nav.breaker.'.$name);

        return is_int($value) && $value > 0 ? $value : $default;
    }

    private function key(NavEnvironment $environment, string $part): string
    {
        return 'invoicing-hu:nav:breaker:'.$environment->value.':'.$part;
    }
}
