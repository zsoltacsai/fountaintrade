<?php

declare(strict_types=1);

namespace App\Actions\Fortify;

use App\Models\User;
use App\Security\TwoFactor\RecoveryCodes;
use App\Security\TwoFactor\TwoFactorAttemptLimiter;
use App\Security\TwoFactor\TwoFactorVerifier;
use FountainTrade\Core\Events\TwoFactorLockedOut;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\ConfirmTwoFactorAuthentication;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;

final class ConfirmTwoFactor extends ConfirmTwoFactorAuthentication
{
    private const string ERROR_BAG = 'confirmTwoFactorAuthentication';

    public function __construct(
        TwoFactorAuthenticationProvider $provider,
        private readonly TwoFactorVerifier $verifier,
        private readonly TwoFactorAttemptLimiter $limiter,
        private readonly RecoveryCodes $recoveryCodes,
    ) {
        parent::__construct($provider);
    }

    /**
     * @param  User  $user
     * @param  mixed  $code
     */
    public function __invoke($user, $code): void
    {
        $this->limiter->ensureNotLocked($user, 'code', self::ERROR_BAG);

        $pending = $user->two_factor_secret !== null && $user->two_factor_confirmed_at === null;

        if (! $pending || ! is_string($code) || ! $this->verifier->verify($user, $code)) {
            $this->limiter->hit($user, TwoFactorLockedOut::STAGE_CONFIRMATION);

            TwoFactorAuthenticationFailed::dispatch($user);

            throw ValidationException::withMessages([
                'code' => [__('The provided two factor authentication code was invalid.')],
            ])->errorBag(self::ERROR_BAG);
        }

        $this->limiter->clear($user);

        $codes = $this->recoveryCodes->generate($user);

        $user->forceFill(['two_factor_confirmed_at' => now()])->save();

        $this->recoveryCodes->discloseOnce($codes);

        TwoFactorAuthenticationConfirmed::dispatch($user);
    }
}
