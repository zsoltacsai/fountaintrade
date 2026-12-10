<?php

declare(strict_types=1);

namespace Tests\Feature\Security\TwoFactor;

use App\Models\User;
use App\Security\TwoFactor\RecoveryCodes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Concerns\InteractsWithTwoFactor;
use Tests\TestCase;

final class TwoFactorChallengeHardeningTest extends TestCase
{
    use InteractsWithTwoFactor;
    use RefreshDatabase;

    private const string SECRET = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';

    protected function setUp(): void
    {
        parent::setUp();

        $this->alignToTimeStep();
    }

    public function test_a_valid_code_signs_the_user_in(): void
    {
        $user = $this->beginChallenge();

        $this->post(route('two-factor.login.store'), ['code' => $this->otpFor(self::SECRET)])
            ->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticatedAs($user);
    }

    public function test_a_code_cannot_be_used_twice(): void
    {
        $user = $this->beginChallenge();
        $code = $this->otpFor(self::SECRET);

        $this->post(route('two-factor.login.store'), ['code' => $code])->assertRedirect(route('dashboard', absolute: false));
        $this->post(route('logout'));

        $this->signInWithPassword($user);
        $this->post(route('two-factor.login.store'), ['code' => $code])->assertSessionHasErrors('code');

        $this->assertGuest();
    }

    public function test_a_code_from_the_previous_step_is_tolerated_but_older_ones_are_not(): void
    {
        $user = $this->beginChallenge();

        $this->post(route('two-factor.login.store'), ['code' => $this->otpFor(self::SECRET, -2)])->assertSessionHasErrors('code');
        $this->assertGuest();

        $this->post(route('two-factor.login.store'), ['code' => $this->otpFor(self::SECRET, -1)])->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticatedAs($user);
    }

    public function test_an_invalid_code_is_rejected_and_audited(): void
    {
        $user = $this->beginChallenge();
        $wrong = $this->otpFor(self::SECRET) === '000000' ? '000001' : '000000';

        $this->post(route('two-factor.login.store'), ['code' => $wrong])->assertSessionHasErrors('code');

        $this->assertGuest();
        $this->assertSame(1, $this->auditCount('auth.two_factor.failed'));
        $this->assertNull($user->fresh()->two_factor_last_used_step);
    }

    public function test_an_empty_submission_is_rejected(): void
    {
        $this->beginChallenge();

        $this->post(route('two-factor.login.store'), [])->assertSessionHasErrors('code');

        $this->assertGuest();
    }

    public function test_a_recovery_code_signs_the_user_in_once_and_is_audited_without_the_code(): void
    {
        $user = $this->beginChallenge();

        $this->post(route('two-factor.login.store'), ['recovery_code' => 'recovery-code-1'])
            ->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticatedAs($user);
        $this->assertSame(1, $this->app->make(RecoveryCodes::class)->remaining($user->fresh()));
        $this->assertSame(1, $this->auditCount('auth.two_factor.recovery_code_used'));
        $this->assertSame(['remaining' => 1], $this->twoFactorAuditContext('auth.two_factor.recovery_code_used'));
        $this->assertAuditHoldsNoSecrets('recovery-code-1', 'recovery-code-2');

        $this->post(route('logout'));
        $this->signInWithPassword($user);

        $this->post(route('two-factor.login.store'), ['recovery_code' => 'recovery-code-1'])->assertSessionHasErrors('recovery_code');
        $this->assertGuest();
    }

    public function test_a_wrong_recovery_code_is_rejected_and_nothing_is_consumed(): void
    {
        $user = $this->beginChallenge();

        $this->post(route('two-factor.login.store'), ['recovery_code' => 'not-a-code'])->assertSessionHasErrors('recovery_code');

        $this->assertGuest();
        $this->assertSame(2, $this->app->make(RecoveryCodes::class)->remaining($user->fresh()));
        $this->assertSame(1, $this->auditCount('auth.two_factor.failed'));
    }

    public function test_a_recovery_code_of_another_user_does_not_work(): void
    {
        User::factory()->withTwoFactor(self::SECRET, 'victim-code')->create();
        $this->beginChallenge();

        $this->post(route('two-factor.login.store'), ['recovery_code' => 'victim-code'])->assertSessionHasErrors('recovery_code');

        $this->assertGuest();
    }

    public function test_too_many_wrong_codes_lock_the_account_even_across_new_sessions(): void
    {
        config(['two-factor.lockout.max_attempts' => 3]);
        $user = $this->beginChallenge();
        $wrong = $this->otpFor(self::SECRET) === '000000' ? '000001' : '000000';

        foreach (range(1, 3) as $ignored) {
            $this->post(route('two-factor.login.store'), ['code' => $wrong])->assertSessionHasErrors('code');
        }

        $this->flushSession();
        $this->signInWithPassword($user);

        $this->post(route('two-factor.login.store'), ['code' => $this->otpFor(self::SECRET)])
            ->assertSessionHasErrors('code');

        $this->assertGuest();
        $this->assertSame(1, $this->auditCount('auth.two_factor.locked_out'));
        $this->assertSame('challenge', $this->twoFactorAuditContext('auth.two_factor.locked_out')['stage']);
    }

    public function test_the_lockout_also_blocks_recovery_codes_and_ends_with_the_decay(): void
    {
        config(['two-factor.lockout.max_attempts' => 2]);
        $user = $this->beginChallenge();

        foreach (range(1, 2) as $ignored) {
            $this->post(route('two-factor.login.store'), ['recovery_code' => 'wrong'])->assertSessionHasErrors('recovery_code');
        }

        $this->post(route('two-factor.login.store'), ['recovery_code' => 'recovery-code-1'])->assertSessionHasErrors('recovery_code');
        $this->assertGuest();
        $this->assertSame(2, $this->app->make(RecoveryCodes::class)->remaining($user->fresh()));

        RateLimiter::clear('two-factor-lockout:'.$user->id);

        $this->post(route('two-factor.login.store'), ['recovery_code' => 'recovery-code-1'])->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticatedAs($user);
    }

    public function test_a_successful_sign_in_resets_the_failure_counter(): void
    {
        config(['two-factor.lockout.max_attempts' => 3]);
        $user = $this->beginChallenge();
        $wrong = $this->otpFor(self::SECRET) === '000000' ? '000001' : '000000';

        $this->post(route('two-factor.login.store'), ['code' => $wrong])->assertSessionHasErrors('code');
        $this->post(route('two-factor.login.store'), ['code' => $wrong])->assertSessionHasErrors('code');
        $this->post(route('two-factor.login.store'), ['code' => $this->otpFor(self::SECRET)])->assertRedirect(route('dashboard', absolute: false));

        $this->assertFalse(RateLimiter::tooManyAttempts('two-factor-lockout:'.$user->id, 1));
    }

    public function test_the_challenge_needs_a_password_login_first(): void
    {
        $user = User::factory()->withTwoFactor(self::SECRET)->create();

        $this->post(route('two-factor.login.store'), ['code' => $this->otpFor(self::SECRET)])
            ->assertRedirect(route('two-factor.login'));

        $this->assertGuest();
        $this->assertNull($user->fresh()->two_factor_last_used_step);
    }

    private function beginChallenge(): User
    {
        $user = User::factory()->withTwoFactor(self::SECRET, 'recovery-code-1', 'recovery-code-2')->create();

        $this->signInWithPassword($user);

        return $user;
    }

    private function signInWithPassword(User $user): void
    {
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('two-factor.login'));
    }
}
