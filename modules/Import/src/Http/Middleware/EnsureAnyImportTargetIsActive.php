<?php

declare(strict_types=1);

namespace FountainTrade\Import\Http\Middleware;

use Closure;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Import\Services\TargetRegistry;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final readonly class EnsureAnyImportTargetIsActive
{
    public const string ALIAS = 'import.available';

    public function __construct(
        private TargetRegistry $targets,
        private FeatureFlags $features,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        foreach ($this->targets->all() as $target) {
            if ($this->features->active($target->featureFlag())) {
                return $next($request);
            }
        }

        throw new NotFoundHttpException;
    }
}
