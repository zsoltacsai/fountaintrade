<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Http\Middleware;

use App\Models\User;
use Closure;
use FountainTrade\Core\Contracts\Authorization\TenantPermissions;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Features\FeatureContext;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantAccess;
use FountainTrade\Core\Contracts\Tenancy\TenantAccessMode;
use FountainTrade\Core\Contracts\Tenancy\TenantDirectory;
use FountainTrade\Core\Contracts\Tenancy\TenantStatus;
use FountainTrade\Pos\Models\Device;
use FountainTrade\Pos\Offline\DeviceRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final readonly class AuthenticatePosDevice
{
    public const string FLAG = 'pos.offline';

    public const string SELL_PERMISSION = 'pos.sales.sell';

    public function __construct(
        private DeviceRegistry $devices,
        private FeatureFlags $features,
        private ManagesTenantContext $context,
        private TenantDirectory $tenants,
        private TenantAccess $access,
        private Entitlements $entitlements,
        private TenantPermissions $permissions,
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
            return $this->reject('unauthenticated', 'The device token is missing, unknown or revoked.', 401);
        }

        if (! $this->features->active(self::FLAG, new FeatureContext($device->tenant_id))) {
            throw new NotFoundHttpException;
        }

        $request->attributes->set('pos.device', $device);

        $response = $this->context->runAs($device->tenant_id, function () use ($device, $request, $next): Response {
            $rejection = $this->rejection($device, $request);

            if ($rejection instanceof JsonResponse) {
                return $rejection;
            }

            $this->devices->touch($device);

            return $next($request);
        });

        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    private function rejection(Device $device, Request $request): ?JsonResponse
    {
        $tenant = $this->tenants->find($device->tenant_id);

        if ($tenant === null || $tenant->summary->status === TenantStatus::Suspended) {
            return $this->reject('tenant_suspended', 'The workspace is suspended.', 503);
        }

        if (! $request->isMethodSafe()
            && $this->access->mode($device->tenant_id) === TenantAccessMode::ReadOnly
            && $this->features->active(TenantAccess::ENFORCEMENT_FLAG, new FeatureContext($device->tenant_id))) {
            return $this->reject('billing_read_only', 'The workspace is read-only.', 503);
        }

        if (! $this->entitlements->hasModule('pos')) {
            return $this->reject('module_not_entitled', 'The POS module is not available for this workspace.', 503);
        }

        $pairedBy = $device->paired_by === null ? null : User::query()->find($device->paired_by);

        if (! $pairedBy instanceof User || ! $this->permissions->allows($pairedBy, self::SELL_PERMISSION)) {
            return $this->reject('device_not_permitted', 'The user who paired this device can no longer sell.', 401);
        }

        return null;
    }

    private function reject(string $code, string $message, int $status): JsonResponse
    {
        return response()->json(['code' => $code, 'message' => $message], $status)->header('Cache-Control', 'no-store');
    }
}
