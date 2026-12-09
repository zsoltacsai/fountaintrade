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
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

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

        $tenantLock = null;
        $globalLock = null;

        try {
            $tenantLock = $this->acquire($repository, 'tenant:'.$this->tenantKey($request), $perTenantSlots, $seconds);

            if ($tenantLock === null) {
                return $this->busy($request, 'tenant');
            }

            $globalLock = $this->acquire($repository, 'global', $globalSlots, $seconds);

            if ($globalLock === null) {
                $this->release($tenantLock);

                return $this->busy($request, 'global');
            }
        } catch (HttpExceptionInterface $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            $this->release($tenantLock);
            $this->release($globalLock);

            Log::warning('The heavy request limiter is unavailable, the request is let through.', ['exception' => $exception::class]);

            return $next($request);
        }

        try {
            return $next($request);
        } finally {
            $this->release($globalLock);
            $this->release($tenantLock);
        }
    }

    private function release(?Lock $lock): void
    {
        if ($lock === null) {
            return;
        }

        try {
            $lock->release();
        } catch (Throwable $exception) {
            Log::warning('A heavy request slot could not be released, it expires on its own.', ['exception' => $exception::class]);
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

    private function busy(Request $request, string $scope): Response
    {
        $retryAfter = max(1, (int) config('heavy-requests.retry_after_seconds'));
        $message = __('errors.heavy_busy');

        if ($request->expectsJson()) {
            return new JsonResponse(
                ['message' => $message, 'scope' => $scope],
                Response::HTTP_TOO_MANY_REQUESTS,
                ['Retry-After' => (string) $retryAfter],
            );
        }

        throw new HttpException(Response::HTTP_TOO_MANY_REQUESTS, $message, null, ['Retry-After' => (string) $retryAfter]);
    }
}
