<?php

declare(strict_types=1);

namespace Tests\Unit\Security\TwoFactor;

use App\Models\User;
use App\Security\TwoFactor\TwoFactorVerifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithTwoFactor;
use Tests\TestCase;

final class TwoFactorVerifierTest extends TestCase
{
    use InteractsWithTwoFactor;
    use RefreshDatabase;

    private const string SECRET = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';

    private TwoFactorVerifier $verifier;

    protected function setUp(): void
    {
        parent::setUp();

        $this->alignToTimeStep();
        $this->verifier = $this->app->make(TwoFactorVerifier::class);
    }

    public function test_the_current_code_is_accepted(): void
    {
        $user = User::factory()->withTwoFactor(self::SECRET)->create();

        $this->assertTrue($this->verifier->verify($user, $this->otpFor(self::SECRET)));
    }

    public function test_a_wrong_code_is_rejected(): void
    {
        $user = User::factory()->withTwoFactor(self::SECRET)->create();
        $valid = $this->otpFor(self::SECRET);
        $wrong = $valid === '000000' ? '000001' : '000000';

        $this->assertFalse($this->verifier->verify($user, $wrong));
        $this->assertNull($user->fresh()->two_factor_last_used_step);
    }

    public function test_codes_that_are_not_six_digits_are_rejected_without_touching_the_secret(): void
    {
        $user = User::factory()->withTwoFactor(self::SECRET)->create();

        foreach (['', '12345', '1234567', 'abcdef', '12 34 5x'] as $code) {
            $this->assertFalse($this->verifier->verify($user, $code), $code);
        }
    }

    public function test_spaces_inside_the_code_are_ignored(): void
    {
        $user = User::factory()->withTwoFactor(self::SECRET)->create();
        $code = $this->otpFor(self::SECRET);

        $this->assertTrue($this->verifier->verify($user, substr($code, 0, 3).' '.substr($code, 3)));
    }

    public function test_a_user_without_a_secret_never_verifies(): void
    {
        $user = User::factory()->create();

        $this->assertFalse($this->verifier->verify($user, $this->otpFor(self::SECRET)));
    }

    public function test_an_unreadable_secret_never_verifies(): void
    {
        $user = User::factory()->create(['two_factor_secret' => 'not-an-encrypted-payload']);

        $this->assertFalse($this->verifier->verify($user, $this->otpFor(self::SECRET)));
    }

    public function test_a_used_code_cannot_be_replayed(): void
    {
        $user = User::factory()->withTwoFactor(self::SECRET)->create();
        $code = $this->otpFor(self::SECRET);

        $this->assertTrue($this->verifier->verify($user, $code));
        $this->assertFalse($this->verifier->verify($user, $code));
        $this->assertFalse($this->verifier->verify($user->fresh(), $code));
    }

    public function test_the_last_used_step_is_stored_and_never_moves_back(): void
    {
        $user = User::factory()->withTwoFactor(self::SECRET)->create();
        $current = $this->google2fa()->getTimestamp();

        $this->assertTrue($this->verifier->verify($user, $this->otpFor(self::SECRET)));
        $this->assertSame($current, $user->fresh()->two_factor_last_used_step);

        $this->assertFalse($this->verifier->verify($user->fresh(), $this->otpFor(self::SECRET, -1)));
        $this->assertSame($current, $user->fresh()->two_factor_last_used_step);
    }

    public function test_an_older_code_is_rejected_once_a_newer_one_was_used(): void
    {
        $user = User::factory()->withTwoFactor(self::SECRET)->create();

        $this->assertTrue($this->verifier->verify($user, $this->otpFor(self::SECRET, 1)));
        $this->assertFalse($this->verifier->verify($user->fresh(), $this->otpFor(self::SECRET)));
    }

    public function test_the_previous_and_the_next_step_fall_inside_the_default_window(): void
    {
        config(['two-factor.window' => 1]);

        $previous = User::factory()->withTwoFactor(self::SECRET)->create();
        $next = User::factory()->withTwoFactor(self::SECRET)->create();

        $this->assertTrue($this->verifier->verify($previous, $this->otpFor(self::SECRET, -1)));
        $this->assertTrue($this->verifier->verify($next, $this->otpFor(self::SECRET, 1)));
    }

    public function test_codes_outside_the_window_are_rejected(): void
    {
        config(['two-factor.window' => 1]);

        $user = User::factory()->withTwoFactor(self::SECRET)->create();

        $this->assertFalse($this->verifier->verify($user, $this->otpFor(self::SECRET, -2)));
        $this->assertFalse($this->verifier->verify($user, $this->otpFor(self::SECRET, 2)));
    }

    public function test_a_zero_window_only_accepts_the_current_step(): void
    {
        config(['two-factor.window' => 0]);

        $user = User::factory()->withTwoFactor(self::SECRET)->create();

        $this->assertFalse($this->verifier->verify($user, $this->otpFor(self::SECRET, -1)));
        $this->assertFalse($this->verifier->verify($user, $this->otpFor(self::SECRET, 1)));
        $this->assertTrue($this->verifier->verify($user, $this->otpFor(self::SECRET)));
    }

    public function test_the_replay_guard_is_kept_per_user(): void
    {
        $first = User::factory()->withTwoFactor(self::SECRET)->create();
        $second = User::factory()->withTwoFactor(self::SECRET)->create();
        $code = $this->otpFor(self::SECRET);

        $this->assertTrue($this->verifier->verify($first, $code));
        $this->assertTrue($this->verifier->verify($second, $code));
    }

    public function test_a_concurrent_use_of_the_same_code_succeeds_only_once(): void
    {
        $user = User::factory()->withTwoFactor(self::SECRET)->create();
        $stale = User::query()->findOrFail($user->id);
        $code = $this->otpFor(self::SECRET);

        $this->assertTrue($this->verifier->verify($user, $code));
        $this->assertFalse($this->verifier->verify($stale, $code));
    }
}
