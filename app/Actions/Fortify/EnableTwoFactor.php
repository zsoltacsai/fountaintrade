<?php

declare(strict_types=1);

namespace App\Actions\Fortify;

use App\Models\User;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\Events\TwoFactorAuthenticationEnabled;
use Laravel\Fortify\Fortify;
use PragmaRX\Google2FA\Google2FA;

final class EnableTwoFactor extends EnableTwoFactorAuthentication
{
    public function __construct(
        TwoFactorAuthenticationProvider $provider,
        private readonly Google2FA $google2fa,
    ) {
        parent::__construct($provider);
    }

    /**
     * @param  User  $user
     * @param  bool  $force
     */
    public function __invoke($user, $force = false): void
    {
        if ($user->two_factor_confirmed_at !== null) {
            return;
        }

        if ($user->two_factor_secret !== null && $force !== true) {
            return;
        }

        $user->forceFill([
            'two_factor_secret' => Fortify::currentEncrypter()->encrypt(
                $this->google2fa->generateSecretKey(max(16, (int) config('two-factor.secret_length', 32))),
            ),
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_last_used_step' => null,
        ])->save();

        TwoFactorAuthenticationEnabled::dispatch($user);
    }
}
