<?php

declare(strict_types=1);

namespace FountainTrade\Core\Http\Middleware;

use App\Models\User;
use Closure;
use FountainTrade\Core\Authorization\TenantPermissionResolver;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

final readonly class RequireOwnerTwoFactor
{
    public const array ALLOWED_ROUTES = [
        'security.edit',
        'user-password.update',
        'two-factor.enable',
        'two-factor.confirm',
        'two-factor.disable',
        'two-factor.qr-code',
        'two-factor.secret-key',
        'two-factor.recovery-codes',
        'two-factor.regenerate-recovery-codes',
        'password.confirm',
        'password.confirm.store',
        'password.confirmation',
        'verification.notice',
        'verification.verify',
        'verification.send',
        'logout',
        'locale.update',
    ];

    public function __construct(
        private TenantContext $tenantContext,
        private TenantPermissionResolver $permissions,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || $user->hasEnabledTwoFactorAuthentication() || ! $this->requiresTwoFactor($user)) {
            return $next($request);
        }

        if ($request->routeIs(...self::ALLOWED_ROUTES)) {
            return $next($request);
        }

        $message = __('core::roles.two_factor_required');

        if ($request->expectsJson() && ! $request->inertia()) {
            return response()->json(['message' => $message], Response::HTTP_FORBIDDEN);
        }

        Inertia::flash('toast', ['type' => 'error', 'message' => $message]);

        return redirect()->route('security.edit');
    }

    private function requiresTwoFactor(User $user): bool
    {
        if ($this->tenantContext->currentTenantId() !== null) {
            return $this->permissions->hasRole($user, SystemRole::Owner);
        }

        return $this->permissions->tenantsWhereUserHas($user, SystemRole::Owner) !== [];
    }
}
