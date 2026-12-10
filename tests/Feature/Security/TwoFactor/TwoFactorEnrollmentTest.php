<?php

declare(strict_types=1);

namespace Tests\Feature\Security\TwoFactor;

use App\Models\User;
use App\Security\TwoFactor\RecoveryCodes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Fortify\Fortify;
use Tests\Concerns\InteractsWithTwoFactor;
use Tests\TestCase;

final class TwoFactorEnrollmentTest extends TestCase
{
    use InteractsWithTwoFactor;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->alignToTimeStep();
    }

    public function test_enrolling_creates_a_pending_encrypted_secret_without_recovery_codes(): void
    {
        $user = User::factory()->create();

        $secret = $this->startEnrollment($user);

        $user->refresh();
        $this->assertMatchesRegularExpression('/^[A-Z2-7]{32}$/', $secret);
        $this->assertNotSame($secret, $user->getRawOriginal('two_factor_secret'));
        $this->assertStringNotContainsString($secret, (string) $user->getRawOriginal('two_factor_secret'));
        $this->assertNull($user->two_factor_confirmed_at);
        $this->assertNull($user->two_factor_recovery_codes);
        $this->assertFalse($user->hasEnabledTwoFactorAuthentication());
    }

    public function test_the_qr_code_carries_an_otpauth_uri_and_is_not_cacheable(): void
    {
        config(['app.name' => 'Vendolum']);
        $user = User::factory()->create(['email' => 'qr@example.test']);
        $secret = $this->startEnrollment($user);

        $response = $this->actingAs($user)
            ->withSession($this->confirmedPassword())
            ->getJson(route('two-factor.qr-code'))
            ->assertOk()
            ->assertJsonStructure(['svg', 'url']);

        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertStringStartsWith('<svg', $response->json('svg'));

        $uri = (string) $response->json('url');
        $this->assertStringStartsWith('otpauth://totp/Vendolum:qr%40example.test', $uri);
        $this->assertStringContainsString('secret='.$secret, $uri);
        $this->assertStringContainsString('issuer=Vendolum', $uri);
    }

    public function test_the_setup_key_is_available_as_text_for_manual_entry(): void
    {
        $user = User::factory()->create();
        $secret = $this->startEnrollment($user);

        $response = $this->actingAs($user)
            ->withSession($this->confirmedPassword())
            ->getJson(route('two-factor.secret-key'))
            ->assertOk()
            ->assertExactJson(['secretKey' => $secret]);

        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function test_the_secret_is_not_served_without_a_pending_enrollment(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->withSession($this->confirmedPassword())->getJson(route('two-factor.qr-code'))->assertNotFound();
        $this->actingAs($user)->withSession($this->confirmedPassword())->getJson(route('two-factor.secret-key'))->assertNotFound();
    }

    public function test_the_secret_is_not_served_again_once_the_enrollment_is_confirmed(): void
    {
        $user = User::factory()->withTwoFactor()->create();

        $this->actingAs($user)->withSession($this->confirmedPassword())->getJson(route('two-factor.qr-code'))->assertNotFound();
        $this->actingAs($user)->withSession($this->confirmedPassword())->getJson(route('two-factor.secret-key'))->assertNotFound();
    }

    public function test_enrolling_needs_a_recent_password_confirmation(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson(route('two-factor.enable'))->assertStatus(423);
        $this->actingAs($user)->getJson(route('two-factor.qr-code'))->assertStatus(423);

        $this->assertNull($user->fresh()->two_factor_secret);
    }

    public function test_the_two_factor_routes_need_a_signed_in_user(): void
    {
        $this->postJson(route('two-factor.enable'))->assertUnauthorized();
        $this->postJson(route('two-factor.confirm'), ['code' => '123456'])->assertUnauthorized();
        $this->deleteJson(route('two-factor.disable'))->assertUnauthorized();
        $this->getJson(route('two-factor.qr-code'))->assertUnauthorized();
        $this->postJson(route('two-factor.regenerate-recovery-codes'))->assertUnauthorized();
    }

    public function test_an_unconfirmed_enrollment_does_not_turn_two_factor_on(): void
    {
        $user = User::factory()->create();
        $this->startEnrollment($user);

        $this->post(route('logout'));

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticatedAs($user);
    }

    public function test_a_wrong_code_does_not_confirm_the_enrollment(): void
    {
        $user = User::factory()->create();
        $secret = $this->startEnrollment($user);
        $valid = $this->otpFor($secret);
        $wrong = $valid === '000000' ? '000001' : '000000';

        $this->actingAs($user)
            ->withSession($this->confirmedPassword())
            ->post(route('two-factor.confirm'), ['code' => $wrong])
            ->assertSessionHasErrors('code', errorBag: 'confirmTwoFactorAuthentication');

        $user->refresh();
        $this->assertNull($user->two_factor_confirmed_at);
        $this->assertNull($user->two_factor_recovery_codes);
        $this->assertFalse($user->hasEnabledTwoFactorAuthentication());

        $this->assertSame(1, $this->auditCount('auth.two_factor.failed'));
        $this->assertAuditHoldsNoSecrets($wrong, $secret);
    }

    public function test_confirming_with_a_valid_code_turns_it_on_and_shows_the_recovery_codes_once(): void
    {
        $user = User::factory()->create();
        $secret = $this->startEnrollment($user);

        $response = $this->actingAs($user)
            ->withSession($this->confirmedPassword())
            ->post(route('two-factor.confirm'), ['code' => $this->otpFor($secret)])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $user->refresh();
        $this->assertTrue($user->hasEnabledTwoFactorAuthentication());
        $this->assertNotNull($user->two_factor_confirmed_at);
        $this->assertSame(8, $this->app->make(RecoveryCodes::class)->remaining($user));

        $codes = $this->flashedRecoveryCodes(session('inertia.flash_data', []));
        $this->assertCount(8, $codes);

        $stored = Fortify::currentEncrypter()->decrypt((string) $user->two_factor_recovery_codes);

        foreach ($codes as $code) {
            $this->assertStringNotContainsString($code, $stored);
        }
    }

    public function test_the_code_used_for_confirmation_cannot_be_replayed_at_sign_in(): void
    {
        $user = User::factory()->create();
        $secret = $this->startEnrollment($user);
        $code = $this->otpFor($secret);

        $this->actingAs($user)
            ->withSession($this->confirmedPassword())
            ->post(route('two-factor.confirm'), ['code' => $code])
            ->assertSessionHasNoErrors();

        $this->post(route('logout'));

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('two-factor.login'));

        $this->post(route('two-factor.login.store'), ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_a_confirmed_enrollment_cannot_be_restarted_or_overwritten(): void
    {
        $user = User::factory()->withTwoFactor()->create();
        $before = $user->two_factor_secret;

        $this->actingAs($user)->withSession($this->confirmedPassword())->post(route('two-factor.enable'))->assertRedirect();
        $this->actingAs($user)->withSession($this->confirmedPassword())->post(route('two-factor.enable'), ['force' => true])->assertRedirect();

        $this->assertSame($before, $user->fresh()->two_factor_secret);
        $this->assertTrue($user->fresh()->hasEnabledTwoFactorAuthentication());
    }

    public function test_a_pending_enrollment_keeps_its_secret_unless_restarted_on_purpose(): void
    {
        $user = User::factory()->create();
        $secret = $this->startEnrollment($user);

        $this->actingAs($user)->withSession($this->confirmedPassword())->post(route('two-factor.enable'))->assertRedirect();
        $this->assertSame($secret, $this->secretOf($user));

        $this->actingAs($user)->withSession($this->confirmedPassword())->post(route('two-factor.enable'), ['force' => true])->assertRedirect();
        $this->assertNotSame($secret, $this->secretOf($user));
    }

    public function test_the_recovery_codes_cannot_be_read_back(): void
    {
        $user = User::factory()->withTwoFactor()->create();

        $this->actingAs($user)
            ->withSession($this->confirmedPassword())
            ->getJson(route('two-factor.recovery-codes'))
            ->assertStatus(410);
    }

    public function test_regenerating_replaces_the_codes_and_shows_the_new_ones_once(): void
    {
        $user = User::factory()->withTwoFactor('JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP', 'old-code')->create();

        $response = $this->actingAs($user)
            ->withSession($this->confirmedPassword())
            ->post(route('two-factor.regenerate-recovery-codes'))
            ->assertRedirect();

        $codes = $this->flashedRecoveryCodes(session('inertia.flash_data', []));
        $this->assertCount(8, $codes);

        $recovery = $this->app->make(RecoveryCodes::class);
        $this->assertNull($recovery->consume($user->fresh(), 'old-code'));
        $this->assertSame(7, $recovery->consume($user->fresh(), $codes[0]));
        $this->assertSame(1, $this->auditCount('auth.two_factor.recovery_codes_regenerated'));
    }

    public function test_recovery_codes_are_not_generated_without_an_active_two_factor(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession($this->confirmedPassword())
            ->post(route('two-factor.regenerate-recovery-codes'))
            ->assertRedirect();

        $this->assertNull($user->fresh()->two_factor_recovery_codes);
    }

    public function test_disabling_clears_every_two_factor_field(): void
    {
        $user = User::factory()->withTwoFactor()->create(['two_factor_last_used_step' => 123]);

        $this->actingAs($user)
            ->withSession($this->confirmedPassword())
            ->delete(route('two-factor.disable'))
            ->assertRedirect();

        $user->refresh();
        $this->assertNull($user->two_factor_secret);
        $this->assertNull($user->two_factor_recovery_codes);
        $this->assertNull($user->two_factor_confirmed_at);
        $this->assertNull($user->two_factor_last_used_step);
    }

    public function test_the_confirmation_is_locked_after_too_many_wrong_codes(): void
    {
        config(['two-factor.lockout.max_attempts' => 3]);
        $user = User::factory()->create();
        $secret = $this->startEnrollment($user);
        $wrong = $this->otpFor($secret) === '000000' ? '000001' : '000000';

        foreach (range(1, 3) as $ignored) {
            $this->actingAs($user)
                ->withSession($this->confirmedPassword())
                ->post(route('two-factor.confirm'), ['code' => $wrong])
                ->assertSessionHasErrors('code', errorBag: 'confirmTwoFactorAuthentication');
        }

        $this->actingAs($user)
            ->withSession($this->confirmedPassword())
            ->post(route('two-factor.confirm'), ['code' => $this->otpFor($secret)])
            ->assertSessionHasErrors('code', errorBag: 'confirmTwoFactorAuthentication');

        $this->assertNull($user->fresh()->two_factor_confirmed_at);
        $this->assertSame(1, $this->auditCount('auth.two_factor.locked_out'));
        $this->assertSame('confirmation', $this->twoFactorAuditContext('auth.two_factor.locked_out')['stage']);

        RateLimiter::clear('two-factor-lockout:'.$user->id);

        $this->actingAs($user)
            ->withSession($this->confirmedPassword())
            ->post(route('two-factor.confirm'), ['code' => $this->otpFor($secret)])
            ->assertSessionHasNoErrors();

        $this->assertTrue($user->fresh()->hasEnabledTwoFactorAuthentication());
    }

    public function test_a_user_cannot_confirm_with_the_code_of_another_users_secret(): void
    {
        $victim = User::factory()->withTwoFactor('JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP')->create();
        $attacker = User::factory()->create();
        $this->startEnrollment($attacker);

        $this->actingAs($attacker)
            ->withSession($this->confirmedPassword())
            ->post(route('two-factor.confirm'), ['code' => $this->otpFor('JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP')])
            ->assertSessionHasErrors('code', errorBag: 'confirmTwoFactorAuthentication');

        $this->assertNull($attacker->fresh()->two_factor_confirmed_at);
        $this->assertNull($victim->fresh()->two_factor_last_used_step);
    }

    public function test_a_user_only_ever_reaches_their_own_enrollment(): void
    {
        $victim = User::factory()->withTwoFactor()->create();
        $other = User::factory()->create();

        $this->actingAs($other)->withSession($this->confirmedPassword())->delete(route('two-factor.disable'), ['id' => $victim->id, 'user_id' => $victim->id])->assertRedirect();
        $this->actingAs($other)->withSession($this->confirmedPassword())->post(route('two-factor.regenerate-recovery-codes'), ['id' => $victim->id])->assertRedirect();
        $this->actingAs($other)->withSession($this->confirmedPassword())->getJson(route('two-factor.secret-key'))->assertNotFound();

        $victim->refresh();
        $this->assertTrue($victim->hasEnabledTwoFactorAuthentication());
        $this->assertSame(2, $this->app->make(RecoveryCodes::class)->remaining($victim));
    }

    public function test_the_enrollment_is_audited_without_any_secret(): void
    {
        $user = User::factory()->create();
        $secret = $this->startEnrollment($user);

        $response = $this->actingAs($user)
            ->withSession($this->confirmedPassword())
            ->post(route('two-factor.confirm'), ['code' => $this->otpFor($secret)]);

        $codes = $this->flashedRecoveryCodes(session('inertia.flash_data', []));

        $this->actingAs($user)->withSession($this->confirmedPassword())->delete(route('two-factor.disable'));

        foreach (['auth.two_factor.enrollment_started', 'auth.two_factor.enabled', 'auth.two_factor.disabled'] as $action) {
            $this->assertSame(1, $this->auditCount($action), $action);
        }

        $this->assertAuditHoldsNoSecrets($secret, $user->getRawOriginal('two_factor_secret') ?? 'none', ...$codes);
    }

    /**
     * @param  array<string, mixed>  $flash
     * @return list<string>
     */
    private function flashedRecoveryCodes(array $flash): array
    {
        $codes = $flash[RecoveryCodes::FLASH_KEY] ?? [];

        $this->assertIsArray($codes, 'No recovery codes were flashed.');

        return array_values($codes);
    }
}
