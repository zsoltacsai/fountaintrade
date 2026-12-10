<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use JsonException;
use Laravel\Fortify\Fortify;
use PragmaRX\Google2FA\Google2FA;

trait InteractsWithTwoFactor
{
    protected function alignToTimeStep(): void
    {
        $remaining = 30 - (time() % 30);

        if ($remaining <= 2) {
            sleep($remaining + 1);
        }
    }

    protected function google2fa(): Google2FA
    {
        return $this->app->make(Google2FA::class);
    }

    protected function otpFor(string $secret, int $stepOffset = 0): string
    {
        return $this->google2fa()->oathTotp($secret, $this->google2fa()->getTimestamp() + $stepOffset);
    }

    protected function secretOf(User $user): string
    {
        return Fortify::currentEncrypter()->decrypt((string) $user->refresh()->two_factor_secret);
    }

    /**
     * @return array<string, int>
     */
    protected function confirmedPassword(): array
    {
        return ['auth.password_confirmed_at' => time()];
    }

    protected function startEnrollment(User $user): string
    {
        $this->actingAs($user)
            ->withSession($this->confirmedPassword())
            ->post(route('two-factor.enable'))
            ->assertRedirect();

        return $this->secretOf($user);
    }

    /**
     * @return array<string, mixed>
     *
     * @throws JsonException
     */
    protected function twoFactorAuditContext(string $action): array
    {
        $row = DB::table('core_audit_logs')->where('action', $action)->orderByDesc('id')->first();

        $this->assertNotNull($row, sprintf('No audit log entry was recorded for [%s].', $action));

        $decoded = json_decode((string) $row->context, true, 64, JSON_THROW_ON_ERROR);

        return is_array($decoded) ? $decoded : [];
    }

    protected function auditCount(string $action): int
    {
        return DB::table('core_audit_logs')->where('action', $action)->count();
    }

    protected function assertAuditHoldsNoSecrets(string ...$secrets): void
    {
        $everything = DB::table('core_audit_logs')->get()->map(fn (object $row): string => json_encode($row, JSON_THROW_ON_ERROR))->implode("\n");

        foreach ($secrets as $secret) {
            $this->assertStringNotContainsString($secret, $everything);
        }
    }
}
