<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsurePlatformTwoFactor
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof Authenticatable && method_exists($user, 'hasEnabledTwoFactorAuthentication') && ! $user->hasEnabledTwoFactorAuthentication()) {
            return redirect()
                ->route('security.edit')
                ->with('status', 'platform-two-factor-required');
        }

        return $next($request);
    }
}
