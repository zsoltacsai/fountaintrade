<?php

declare(strict_types=1);

namespace FountainTrade\Core\Http\Middleware;

use Closure;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final readonly class EnsureFeatureIsActive
{
    public const string ALIAS = 'feature';

    public function __construct(private FeatureFlags $features) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next, string ...$flags): Response
    {
        if ($flags === []) {
            throw new NotFoundHttpException;
        }

        foreach ($flags as $flag) {
            if (! $this->features->active($flag)) {
                throw new NotFoundHttpException;
            }
        }

        return $next($request);
    }
}
