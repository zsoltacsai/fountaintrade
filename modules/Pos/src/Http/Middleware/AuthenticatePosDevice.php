<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Http\Middleware;

use Closure;
use FountainTrade\Core\Contracts\Features\FeatureContext;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Pos\Offline\DeviceRegistry;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final readonly class AuthenticatePosDevice
{
    public const string FLAG = 'pos.offline';

    public function __construct(
        private DeviceRegistry $devices,
        private FeatureFlags $features,
        private ManagesTenantContext $context,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $request->headers->set('Accept', 'application/json');

        $token = $request->bearerToken();
        $device = $token === null ? null : $this->devices->authenticate($token);

        if ($device === null) {
            return response()->json(['code' => 'unauthenticated', 'message' => 'The device token is missing, unknown or revoked.'], 401)
                ->header('Cache-Control', 'no-store');
        }

        if (! $this->features->active(self::FLAG, new FeatureContext($device->tenant_id))) {
            throw new NotFoundHttpException;
        }

        $request->attributes->set('pos.device', $device);

        $response = $this->context->runAs($device->tenant_id, function () use ($device, $request, $next): Response {
            $this->devices->touch($device);

            return $next($request);
        });

        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}
