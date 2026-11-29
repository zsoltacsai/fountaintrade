<?php

declare(strict_types=1);

namespace FountainTrade\Core\Http\Middleware;

use Closure;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final readonly class EnsureEntitled
{
    public const string ALIAS = 'entitlement';

    public function __construct(private Entitlements $entitlements) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next, string ...$requirements): Response
    {
        if ($requirements === []) {
            throw new AccessDeniedHttpException(__('core::entitlements.errors.module_not_entitled'));
        }

        try {
            foreach ($requirements as $requirement) {
                $isFeature = str_contains($requirement, '.');
                $allowed = $isFeature
                    ? $this->entitlements->canUseFeature($requirement)
                    : $this->entitlements->hasModule($requirement);

                if (! $allowed) {
                    throw new AccessDeniedHttpException(
                        $isFeature
                            ? __('core::entitlements.errors.feature_not_entitled')
                            : __('core::entitlements.errors.module_not_entitled'),
                    );
                }
            }
        } catch (MissingTenantContext) {
            throw new NotFoundHttpException;
        }

        return $next($request);
    }
}
