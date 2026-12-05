<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use FountainTrade\Core\Contracts\Authorization\PlatformAdministration;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final readonly class EnsureConcealedPlatformAdministrator
{
    public function __construct(private PlatformAdministration $administration) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof Authenticatable || ! $this->administration->isAdministrator($user)) {
            throw new NotFoundHttpException(sprintf('The route %s could not be found.', $request->path()));
        }

        return $next($request);
    }
}
