<?php

declare(strict_types=1);

namespace FountainTrade\Import\Http\Middleware;

use Closure;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Import\ImportTarget;
use FountainTrade\Import\Services\TargetRegistry;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final readonly class EnsureImportTargetEnabled
{
    public function __construct(
        private TargetRegistry $registry,
        private FeatureFlags $features,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $enabled = array_any(
            $this->registry->all(),
            fn (ImportTarget $target): bool => $this->features->active($target->featureFlag()),
        );

        if (! $enabled) {
            throw new NotFoundHttpException;
        }

        return $next($request);
    }
}
