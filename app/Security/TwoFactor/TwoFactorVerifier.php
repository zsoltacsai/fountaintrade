<?php

declare(strict_types=1);

namespace App\Security\TwoFactor;

use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Laravel\Fortify\Fortify;
use PragmaRX\Google2FA\Google2FA;

final readonly class TwoFactorVerifier
{
    public function __construct(private Google2FA $google2fa) {}

    public function verify(User $user, string $code): bool
    {
        $code = preg_replace('/\s+/', '', $code) ?? '';

        if (preg_match('/^\d{6}$/', $code) !== 1 || ! is_string($user->two_factor_secret)) {
            return false;
        }

        try {
            $secret = Fortify::currentEncrypter()->decrypt($user->two_factor_secret);
        } catch (DecryptException) {
            return false;
        }

        if (! is_string($secret)) {
            return false;
        }

        $this->google2fa->setWindow(max(0, (int) config('two-factor.window', 1)));

        $step = $this->google2fa->verifyKeyNewer($secret, $code, (int) ($user->two_factor_last_used_step ?? 0));

        if (! is_int($step)) {
            return false;
        }

        return $this->claim($user, $step);
    }

    private function claim(User $user, int $step): bool
    {
        $claimed = User::query()
            ->whereKey($user->getKey())
            ->where(static fn ($query) => $query
                ->whereNull('two_factor_last_used_step')
                ->orWhere('two_factor_last_used_step', '<', $step))
            ->toBase()
            ->update(['two_factor_last_used_step' => $step]) === 1;

        if ($claimed) {
            $user->forceFill(['two_factor_last_used_step' => $step])->syncOriginalAttribute('two_factor_last_used_step');
        }

        return $claimed;
    }
}
