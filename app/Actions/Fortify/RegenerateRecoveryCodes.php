<?php

declare(strict_types=1);

namespace App\Actions\Fortify;

use App\Models\User;
use App\Security\TwoFactor\RecoveryCodes;
use Laravel\Fortify\Actions\GenerateNewRecoveryCodes;
use Laravel\Fortify\Events\RecoveryCodesGenerated;

final class RegenerateRecoveryCodes extends GenerateNewRecoveryCodes
{
    public function __construct(private readonly RecoveryCodes $recoveryCodes) {}

    /**
     * @param  User  $user
     */
    public function __invoke($user): void
    {
        if (! $user->hasEnabledTwoFactorAuthentication()) {
            return;
        }

        $this->recoveryCodes->discloseOnce($this->recoveryCodes->generate($user));

        RecoveryCodesGenerated::dispatch($user);
    }
}
