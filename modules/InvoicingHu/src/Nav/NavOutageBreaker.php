<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Nav;

use Carbon\CarbonImmutable;
use FountainTrade\Invoicing\Contracts\Country\AuthorityOpenOutage;
use FountainTrade\Invoicing\Contracts\Country\AuthorityOutage;
use FountainTrade\Invoicing\Contracts\NavEnvironment;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

final readonly class NavOutageBreaker
{
    public const string MAINTENANCE_MODE = 'MAINTENANCE_MODE';

    private const int OPEN_TTL_SECONDS = 86400;

    public function __construct(private NavOutageLog $log) {}

    /**
     * @return list<AuthorityOutage>
     */
    public function outagesSince(NavEnvironment $environment, int $tenantId, CarbonImmutable $since): array
    {
        return $this->log->since(
            $environment,
            $tenantId,
            $since,
            fn (string $scope): bool => Cache::has($this->key($scope, 'open')),
            CarbonImmutable::now(),
        );
    }

    /**
     * @return list<AuthorityOpenOutage>
     */
    public function openOutages(): array
    {
        return $this->log->open(fn (string $scope): bool => Cache::has($this->key($scope, 'open')));
    }

    public function allows(NavEnvironment $environment, int $tenantId): bool
    {
        foreach ([$this->platformScope($environment), $this->tenantScope($environment, $tenantId)] as $scope) {
            if (Cache::has($this->key($scope, 'open')) && ! Cache::add($this->key($scope, 'probe'), 1, $this->setting('probe_seconds', 30))) {
                return false;
            }
        }

        return true;
    }

    public function isOpen(NavEnvironment $environment, ?int $tenantId = null): bool
    {
        return Cache::has($this->key($this->platformScope($environment), 'open'))
            || ($tenantId !== null && Cache::has($this->key($this->tenantScope($environment, $tenantId), 'open')));
    }

    public function record(NavEnvironment $environment, int $tenantId, NavCallResult $call): void
    {
        if ($call->errorCode === self::MAINTENANCE_MODE) {
            $this->open($this->platformScope($environment), $environment, null, $call);

            return;
        }

        if ($this->indicatesOutage($call)) {
            $this->failure($environment, $tenantId, $call);

            return;
        }

        if ($call->httpStatus !== null) {
            $this->recovered($this->tenantScope($environment, $tenantId), $environment, $tenantId);
            $this->recovered($this->platformScope($environment), $environment, null);
        }
    }

    private function indicatesOutage(NavCallResult $call): bool
    {
        return $call->noResponse || ($call->httpStatus !== null && $call->httpStatus >= 500);
    }

    private function failure(NavEnvironment $environment, int $tenantId, NavCallResult $call): void
    {
        $scope = $this->tenantScope($environment, $tenantId);

        if (Cache::has($this->key($scope, 'open'))) {
            return;
        }

        $counter = $this->key($scope, 'failures');
        Cache::add($counter, 0, $this->setting('window_seconds', 60));

        if ((int) Cache::increment($counter) >= $this->setting('threshold', 3)) {
            $this->open($scope, $environment, $tenantId, $call);
        }
    }

    private function open(string $scope, NavEnvironment $environment, ?int $tenantId, NavCallResult $call): void
    {
        if (! Cache::add($this->key($scope, 'open'), now()->getTimestamp(), self::OPEN_TTL_SECONDS)) {
            return;
        }

        Cache::put($this->key($scope, 'probe'), 1, $this->setting('probe_seconds', 30));
        $this->log->started($environment, $tenantId, $scope, CarbonImmutable::now());
        Log::error('invoicing_hu.nav.outage_started', ['environment' => $environment->value, 'scope' => $tenantId === null ? 'platform' : 'tenant', 'tenant_id' => $tenantId, 'code' => $call->errorCode]);
    }

    private function recovered(string $scope, NavEnvironment $environment, ?int $tenantId): void
    {
        Cache::forget($this->key($scope, 'failures'));
        $openedAt = Cache::pull($this->key($scope, 'open'));

        if ($openedAt === null) {
            return;
        }

        Cache::forget($this->key($scope, 'probe'));
        $this->log->ended($scope, CarbonImmutable::now());
        Log::notice('invoicing_hu.nav.outage_ended', [
            'environment' => $environment->value,
            'scope' => $tenantId === null ? 'platform' : 'tenant',
            'tenant_id' => $tenantId,
            'started_at' => is_int($openedAt) ? $openedAt : null,
            'duration_seconds' => is_int($openedAt) ? max(0, now()->getTimestamp() - $openedAt) : null,
        ]);
    }

    private function setting(string $name, int $default): int
    {
        $value = config('invoicing-hu.nav.breaker.'.$name);

        return is_int($value) && $value > 0 ? $value : $default;
    }

    private function platformScope(NavEnvironment $environment): string
    {
        return $environment->value.':platform';
    }

    private function tenantScope(NavEnvironment $environment, int $tenantId): string
    {
        return $environment->value.':tenant:'.$tenantId;
    }

    private function key(string $scope, string $part): string
    {
        return 'invoicing-hu:nav:breaker:'.$scope.':'.$part;
    }
}
