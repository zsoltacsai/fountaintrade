<?php

declare(strict_types=1);

namespace FountainTrade\Core\Http\Middleware;

use App\Models\User;
use Closure;
use FountainTrade\Core\Contracts\Authorization\TwoFactorRequirement;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

final readonly class RequireTwoFactor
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
        'core.tenants.index',
        'core.tenants.switch',
    ];

    public function __construct(private TwoFactorRequirement $requirement) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || ! $user->hasVerifiedEmail() || $user->hasEnabledTwoFactorAuthentication() || ! $this->requirement->isRequiredFor($user)) {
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
}
