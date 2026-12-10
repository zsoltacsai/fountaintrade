<?php

declare(strict_types=1);

namespace App\Security\TwoFactor;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\RecoveryCode;

final class RecoveryCodes
{
    public const string FLASH_KEY = 'twoFactorRecoveryCodes';

    private const int FORMAT_VERSION = 2;

    /**
     * @return list<string>
     */
    public function generate(User $user): array
    {
        $codes = [];

        for ($index = 0; $index < max(1, (int) config('two-factor.recovery_codes', 8)); $index++) {
            $codes[] = RecoveryCode::generate();
        }

        $user->forceFill([
            'two_factor_recovery_codes' => $this->encode(array_map($this->hash(...), $codes)),
        ])->save();

        return $codes;
    }

    /**
     * @param  list<string>  $codes
     */
    public function discloseOnce(array $codes): void
    {
        Inertia::flash(self::FLASH_KEY, $codes);
    }

    public function remaining(User $user): int
    {
        return count($this->hashes($user->two_factor_recovery_codes));
    }

    public function consume(User $user, string $code): ?int
    {
        $code = trim($code);

        if ($code === '') {
            return null;
        }

        $remaining = DB::transaction(function () use ($user, $code): ?int {
            $locked = User::query()->lockForUpdate()->find($user->getKey());

            if (! $locked instanceof User) {
                return null;
            }

            $hashes = $this->hashes($locked->two_factor_recovery_codes);
            $candidate = $this->hash($code);
            $matched = null;

            foreach ($hashes as $position => $hash) {
                if (hash_equals($hash, $candidate)) {
                    $matched = $position;
                }
            }

            if ($matched === null) {
                return null;
            }

            unset($hashes[$matched]);
            $hashes = array_values($hashes);

            $locked->forceFill(['two_factor_recovery_codes' => $this->encode($hashes)])->save();

            return count($hashes);
        });

        if ($remaining !== null) {
            $user->refresh();
        }

        return $remaining;
    }

    private function hash(string $code): string
    {
        return hash('sha256', $code);
    }

    /**
     * @param  list<string>  $hashes
     */
    private function encode(array $hashes): string
    {
        return Fortify::currentEncrypter()->encrypt(json_encode([
            'version' => self::FORMAT_VERSION,
            'hashes' => $hashes,
        ], JSON_THROW_ON_ERROR));
    }

    /**
     * @return list<string>
     */
    private function hashes(?string $stored): array
    {
        if ($stored === null || $stored === '') {
            return [];
        }

        $payload = json_decode(Fortify::currentEncrypter()->decrypt($stored), true);

        if (! is_array($payload) || ($payload['version'] ?? null) !== self::FORMAT_VERSION || ! is_array($payload['hashes'] ?? null)) {
            return [];
        }

        return array_values(array_filter($payload['hashes'], is_string(...)));
    }
}
