<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Http\Middleware;

use Closure;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Http\Request;
use Illuminate\Support\ViewErrorBag;
use Symfony\Component\HttpFoundation\Response;

final readonly class GuardSaleSubmission
{
    public const string HEADER = 'X-Sale-Key';

    private const int TTL_SECONDS = 600;

    public function __construct(
        private Repository $cache,
        private TenantContext $tenantContext,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $key = $request->header(self::HEADER);

        if (! is_string($key) || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $key) !== 1) {
            return $next($request);
        }

        $cacheKey = sprintf(
            'pos:sale-key:%s:%s:%s',
            (string) ($this->tenantContext->currentTenantId() ?? '0'),
            (string) ($request->user()?->getAuthIdentifier() ?? '0'),
            strtolower($key),
        );

        if (! $this->cache->add($cacheKey, true, self::TTL_SECONDS)) {
            return $this->duplicate($request);
        }

        $response = $next($request);

        if ($this->failed($request, $response)) {
            $this->cache->forget($cacheKey);
        }

        return $response;
    }

    private function failed(Request $request, Response $response): bool
    {
        if ($response->getStatusCode() >= 400) {
            return true;
        }

        if (! $response->isRedirection() || ! $request->hasSession()) {
            return false;
        }

        $errors = $request->session()->get('errors');

        return $errors instanceof ViewErrorBag && $errors->any();
    }

    private function duplicate(Request $request): Response
    {
        $message = __('pos::pos.till.errors.duplicate');

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['message' => $message, 'errors' => ['sale' => [$message]]], 409);
        }

        return back()->withErrors(['sale' => $message]);
    }
}
