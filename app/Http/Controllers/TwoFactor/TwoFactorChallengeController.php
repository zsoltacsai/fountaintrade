<?php

declare(strict_types=1);

namespace App\Http\Controllers\TwoFactor;

use App\Models\User;
use App\Security\TwoFactor\RecoveryCodes;
use App\Security\TwoFactor\TwoFactorAttemptLimiter;
use App\Security\TwoFactor\TwoFactorVerifier;
use Carbon\CarbonImmutable;
use FountainTrade\Core\Events\TwoFactorLockedOut;
use FountainTrade\Core\Events\TwoFactorRecoveryCodeUsed;
use Illuminate\Contracts\Auth\StatefulGuard;
use Laravel\Fortify\Contracts\FailedTwoFactorLoginResponse;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;
use Laravel\Fortify\Events\ValidTwoFactorAuthenticationCodeProvided;
use Laravel\Fortify\Http\Controllers\TwoFactorAuthenticatedSessionController;
use Laravel\Fortify\Http\Requests\TwoFactorLoginRequest;

final class TwoFactorChallengeController extends TwoFactorAuthenticatedSessionController
{
    public function __construct(
        StatefulGuard $guard,
        private readonly TwoFactorVerifier $verifier,
        private readonly TwoFactorAttemptLimiter $limiter,
        private readonly RecoveryCodes $recoveryCodes,
    ) {
        parent::__construct($guard);
    }

    public function store(TwoFactorLoginRequest $request)
    {
        $user = $request->challengedUser();
        $usesRecoveryCode = $request->filled('recovery_code');

        if (! $user instanceof User) {
            return app(FailedTwoFactorLoginResponse::class)->toResponse($request);
        }

        $this->limiter->ensureNotLocked($user, $usesRecoveryCode ? 'recovery_code' : 'code');

        $remaining = null;

        if ($usesRecoveryCode) {
            $remaining = $this->recoveryCodes->consume($user, $request->string('recovery_code')->toString());
            $valid = $remaining !== null;
        } else {
            $valid = $request->filled('code') && $this->verifier->verify($user, $request->string('code')->toString());
        }

        if (! $valid) {
            $this->limiter->hit($user, TwoFactorLockedOut::STAGE_CHALLENGE);

            event(new TwoFactorAuthenticationFailed($user));

            return app(FailedTwoFactorLoginResponse::class)->toResponse($request);
        }

        $this->limiter->clear($user);
        $request->session()->forget('login.id');

        if ($remaining !== null) {
            event(new TwoFactorRecoveryCodeUsed((int) $user->getKey(), $remaining, CarbonImmutable::now()));
        }

        event(new ValidTwoFactorAuthenticationCodeProvided($user));

        $this->guard->login($user, $request->remember());
        $request->session()->regenerate();

        return app(TwoFactorLoginResponse::class);
    }
}
