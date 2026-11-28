<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

final class RestrictToInternalNetwork
{
    public const string TOKEN_HEADER = 'X-Health-Token';

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($this->hasValidToken($request) || $this->isInternal($request), 404);

        return $next($request);
    }

    private function hasValidToken(Request $request): bool
    {
        $expected = (string) config('health.token');
        $given = $request->header(self::TOKEN_HEADER);

        return $expected !== '' && is_string($given) && hash_equals($expected, $given);
    }

    private function isInternal(Request $request): bool
    {
        $ip = $request->ip();

        /** @var list<string> $networks */
        $networks = config('health.allowed_networks');

        return $ip !== null && $networks !== [] && IpUtils::checkIp($ip, $networks);
    }
}
