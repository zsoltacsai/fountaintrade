<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use FountainTrade\Core\Contracts\Authorization\PlatformAdministration;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final readonly class EnsurePlatformAdministrator
{
    public function __construct(private PlatformAdministration $administration) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof Authenticatable || ! $this->administration->isAdministrator($user)) {
            abort(403);
        }

        return $next($request);
    }
}
