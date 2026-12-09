<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Contracts\Container\Container;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final readonly class LimitHeavyRequests
{
    public const string TENANT_ATTRIBUTE = 'heavy_request_tenant';

    public function __construct(
        private CacheFactory $cache,
        private Container $container,
    ) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, ?string $perTenant = null, ?string $global = null): Response
    {
        $perTenantSlots = $perTenant !== null ? (int) $perTenant : (int) config('heavy-requests.per_tenant');
        $globalSlots = $global !== null ? (int) $global : (int) config('heavy-requests.global');
        $seconds = max(1, (int) config('heavy-requests.lock_seconds'));
        $store = config('heavy-requests.store');
        $repository = $this->cache->store(is_string($store) && $store !== '' ? $store : null);

        $tenantLock = $this->acquire($repository, 'tenant:'.$this->tenantKey($request), $perTenantSlots, $seconds);

        if ($tenantLock === null) {
            return $this->busy('tenant');
        }

        $globalLock = $this->acquire($repository, 'global', $globalSlots, $seconds);

        if ($globalLock === null) {
            $tenantLock->release();

            return $this->busy('global');
        }

        try {
            return $next($request);
        } finally {
            $globalLock->release();
            $tenantLock->release();
        }
    }

    private function acquire(Repository $repository, string $scope, int $slots, int $seconds): ?Lock
    {
        $store = $repository->getStore();

        if (! $store instanceof LockProvider) {
            return null;
        }

        for ($slot = 0; $slot < max(1, $slots); $slot++) {
            $lock = $store->lock('heavy-requests:'.$scope.':'.$slot, $seconds);

            if ($lock->get()) {
                return $lock;
            }
        }

        return null;
    }

    private function tenantKey(Request $request): string
    {
        $attribute = $request->attributes->get(self::TENANT_ATTRIBUTE);

        if (is_scalar($attribute)) {
            return (string) $attribute;
        }

        if ($this->container->bound(TenantContext::class)) {
            $tenantId = $this->container->make(TenantContext::class)->currentTenantId();

            if ($tenantId !== null) {
                return $tenantId;
            }
        }

        return 'ip:'.$request->ip();
    }

    private function busy(string $scope): JsonResponse
    {
        $retryAfter = max(1, (int) config('heavy-requests.retry_after_seconds'));

        return new JsonResponse(
            ['message' => 'Too many heavy requests in progress.', 'scope' => $scope],
            Response::HTTP_TOO_MANY_REQUESTS,
            ['Retry-After' => (string) $retryAfter],
        );
    }
}
